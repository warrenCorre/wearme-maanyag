<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Assistant\AssistantAgenticTurnService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Sleep;

/**
 * Replays fictional conversations, so a change to Maanyag can be checked the way people really chat.
 *
 * It only reads the store records and saves nothing, but every chat uses real Gemini calls.
 */
#[Signature('assistant:chats {--only= : Run only the chats whose name contains this text} {--show : Print every reply} {--pace=6 : Seconds between questions, to stay under the Gemini limit}')]
#[Description('Replay fictional Maanyag conversations and time each reply')]
class AssistantChats extends Command
{
    public function handle(AssistantAgenticTurnService $turns): int
    {
        $owner = User::query()->where('role', 'store_owner')->where('status', 'active')->first();

        if ($owner === null) {
            $this->error('An active Store Owner is required to replay the chats.');

            return self::FAILURE;
        }

        Auth::setUser($owner);

        /** @var list<array{name: string, turns: list<array{say: string, expect?: string, avoid?: string, file?: string}>}> $chats */
        $chats = json_decode(file_get_contents(base_path('tests/Fixtures/assistant_chats.json')), true, 32, JSON_THROW_ON_ERROR);
        $only = (string) $this->option('only');
        $chats = array_filter($chats, fn (array $chat): bool => $only === '' || str_contains(mb_strtolower($chat['name']), mb_strtolower($only)));
        $seconds = [];
        $failed = 0;

        foreach ($chats as $chat) {
            $this->info($chat['name']);
            $context = [];
            $transcript = [];

            foreach ($chat['turns'] as $turn) {
                Sleep::for((int) $this->option('pace'))->seconds();
                $startedAt = microtime(true);
                $answer = $turns->answer($turn['say'], null, [...$context, 'transcript' => $transcript]);
                $seconds[] = $took = round(microtime(true) - $startedAt, 1);
                $problem = $this->problem($turn, $answer);
                $failed += $problem === null ? 0 : 1;
                $line = sprintf('  %4.1fs  %s', $took, $turn['say']);
                $problem === null ? $this->line($line) : $this->warn("{$line}  ← {$problem}");

                if ($problem !== null || $this->option('show')) {
                    $this->line('         '.str_replace("\n", "\n         ", $answer['message']));
                }

                $context = $answer['visit_context'] ?? [];

                // The page does not keep a failed turn either.
                if ($answer['status'] !== 'unavailable') {
                    array_push($transcript, ['role' => 'owner', 'text' => $turn['say']], ['role' => 'maanyag', 'text' => $answer['message']]);
                }
            }
        }

        if ($seconds === []) {
            $this->error('No chat has that name.');

            return self::FAILURE;
        }

        sort($seconds);
        $this->newLine();
        $this->info(sprintf(
            '%d of %d replies as expected. Half were ready within %.1fs, the slowest took %.1fs.',
            count($seconds) - $failed, count($seconds), $seconds[intdiv(count($seconds) - 1, 2)], end($seconds),
        ));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array{say: string, expect?: string, avoid?: string, file?: string}  $turn
     * @param  array<string, mixed>  $answer
     */
    private function problem(array $turn, array $answer): ?string
    {
        return match (true) {
            $answer['status'] === 'unavailable' => 'no reply',
            isset($turn['file']) && ! str_contains($answer['download'] ?? '', $turn['file']) => 'wrong or missing file',
            isset($turn['expect']) && preg_match('/'.$turn['expect'].'/iu', $answer['message']) !== 1 => 'misses what was asked',
            isset($turn['avoid']) && preg_match('/'.$turn['avoid'].'/iu', $answer['message']) === 1 => 'says something it should not',
            default => null,
        };
    }
}
