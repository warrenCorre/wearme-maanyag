<?php

namespace App\Http\Controllers;

use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\AccountSessionService;
use App\Services\BackLinkService;
use App\Services\ProfilePhotoService;
use App\Services\StoreActivityRecorder;
use App\Services\StoreMailer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class CashierController extends Controller
{
    public function __construct(private StoreActivityRecorder $activities, private AccountSessionService $sessions, private StoreMailer $mailer) {}

    public function index(Request $request): View
    {
        $validator = Validator::make($request->query(), [
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $filterErrors = $validator->errors();
        $filters = $validator->fails() ? [] : $validator->validated();
        $activeStatus = $filters['status'] ?? 'all';

        $query = User::where('role', 'cashier');
        if ($activeStatus !== 'all') {
            $query->where('status', $activeStatus);
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $query->where(function ($inner) use ($like): void {
                $inner->whereRaw("name like ? escape '!'", [$like])
                    ->orWhereRaw("email like ? escape '!'", [$like])
                    ->orWhereRaw("phone like ? escape '!'", [$like]);
            });
        }

        $monthStart = CarbonImmutable::now('Asia/Manila')->startOfMonth();
        $thisMonth = fn (Builder $sales): Builder => $sales
            ->where('transaction_date', '>=', $monthStart->utc())
            ->where('transaction_date', '<', $monthStart->addMonth()->utc());

        $cashiers = $query
            ->withCount(['salesTransactions as month_sales_count' => $thisMonth])
            ->withSum(['salesTransactions as month_sales_total' => $thisMonth], 'total_amount')
            ->orderBy('status')->orderBy('name')->get();

        $allCashiers = User::where('role', 'cashier');
        $totalCount = (clone $allCashiers)->count();
        $activeCount = (clone $allCashiers)->where('status', 'active')->count();

        $baseQuery = array_filter(['q' => $filters['q'] ?? null], fn ($value) => $value !== null && $value !== '');

        return view('cashiers.index', compact(
            'cashiers', 'activeCount', 'totalCount', 'filters', 'filterErrors', 'activeStatus', 'baseQuery'
        ));
    }

    public function create(): View
    {
        return view('cashiers.form', ['cashier' => new User]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateCashier($request);

        DB::transaction(function () use ($validated): void {
            $cashier = User::create([
                ...$validated,
                'role' => 'cashier',
                'status' => 'active',
                'profile_image' => 'default-profile.png',
            ]);
            $this->activities->record('cashier_created', 'cashier', $cashier->id, (int) Auth::id());
        });

        return redirect()->route('cashiers.index')
            ->with('status', 'Cashier account created successfully.');
    }

    public function show(User $cashier): View
    {
        if ($cashier->role !== 'cashier') {
            abort(403);
        }

        $recordedSales = SalesTransaction::query()->where('recorded_by', $cashier->id);
        $salesCount = (clone $recordedSales)->count();
        $lastSale = (clone $recordedSales)->orderByDesc('transaction_date')->first(['transaction_date']);

        return view('cashiers.show', [
            'cashier' => $cashier,
            'salesCount' => $salesCount,
            'lastSaleAt' => $lastSale?->transaction_date,
        ]);
    }

    public function edit(Request $request, User $cashier, BackLinkService $backLink): View
    {
        if ($cashier->role !== 'cashier') {
            abort(403);
        }

        return view('cashiers.form', [
            'cashier' => $cashier,
            'back' => $backLink->for($request, ['cashiers.index', 'cashiers.show']),
        ]);
    }

    public function update(Request $request, User $cashier): RedirectResponse
    {
        if ($cashier->role !== 'cashier') {
            return back()->withErrors([
                'cashier' => 'Only cashier accounts can be managed here.',
            ]);
        }

        $validated = $this->validateCashier($request, $cashier);

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $oldEmail = $cashier->email;

        DB::transaction(function () use ($cashier, $validated): void {
            $cashier->update($validated);
            if ($cashier->wasChanged(['name', 'email', 'phone', 'address', 'password'])) {
                $this->activities->record('cashier_updated', 'cashier', $cashier->id, (int) Auth::id());
            }
            if ($cashier->wasChanged('password')) {
                $this->sessions->end($cashier);
            }
        });

        foreach (['email', 'password'] as $signIn) {
            if ($cashier->wasChanged($signIn)) {
                $this->mailer->noticeOfChange($signIn === 'email' ? $oldEmail : $cashier->email, $signIn, byOwner: true);
            }
        }

        return redirect()->route('cashiers.index')
            ->with('status', 'Cashier account updated successfully.');
    }

    public function toggleStatus(User $cashier): RedirectResponse
    {
        if ($cashier->role !== 'cashier') {
            return back()->withErrors([
                'cashier' => 'Only cashier accounts can be managed here.',
            ]);
        }

        if ($cashier->id === Auth::id()) {
            return back()->withErrors([
                'cashier' => 'You cannot deactivate your own account.',
            ]);
        }

        $newStatus = $cashier->status === 'active' ? 'inactive' : 'active';

        DB::transaction(function () use ($cashier, $newStatus): void {
            $cashier->update(['status' => $newStatus]);
            $this->activities->record('cashier_status_changed', 'cashier', $cashier->id, (int) Auth::id());
            if ($newStatus === 'inactive') {
                $this->sessions->end($cashier);
            }
        });

        return redirect()->route('cashiers.index')
            ->with('status', "Cashier account {$newStatus}.");
    }

    public function destroy(User $cashier, ProfilePhotoService $photos): RedirectResponse
    {
        if ($cashier->role !== 'cashier') {
            return back()->withErrors([
                'cashier' => 'Only cashier accounts can be managed here.',
            ]);
        }

        if ($cashier->status === 'active') {
            return back()->withErrors([
                'cashier' => 'Deactivate the account before deleting it.',
            ]);
        }

        DB::transaction(function () use ($cashier, $photos): void {
            $photos->discard($cashier);
            $cashier->delete();
            $this->activities->record('cashier_deleted', 'cashier', $cashier->id, (int) Auth::id());
            $this->sessions->end($cashier);
        });

        return redirect()->route('cashiers.index')
            ->with('status', 'Cashier account deleted.');
    }

    private function validateCashier(Request $request, ?User $cashier = null): array
    {
        $passwordRules = $cashier?->exists
            ? ['nullable', 'string', Password::defaults(), 'confirmed']
            : ['required', 'string', Password::defaults(), 'confirmed'];

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('tbl_users', 'email')->ignore($cashier?->id),
            ],
            'password' => $passwordRules,
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:255'],
        ]);
    }
}
