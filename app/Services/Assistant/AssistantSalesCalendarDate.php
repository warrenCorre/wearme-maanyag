<?php

namespace App\Services\Assistant;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use DateTimeZone;

class AssistantSalesCalendarDate
{
    public function hasCalendarDayReference(string $turn): bool
    {
        return $this->calendarDayReference($turn) !== null;
    }

    public function calendarDayReference(string $turn): ?string
    {
        return preg_match('/\b(?:\d{4}-\d{2}-\d{2}|[a-z]{3,12}\s+\d{1,2}(?:st|nd|rd|th)?(?:,?\s+\d{4})?|\d{1,2}(?:st|nd|rd|th)?\s+[a-z]{3,12}(?:\s+\d{4})?)\b/iu', $turn, $matches) === 1
            ? $matches[0] : null;
    }

    public function validDate(mixed $date, CarbonInterface $referenceDate): bool
    {
        if (! is_string($date) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $date) !== 1) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Manila'));

        return $parsed !== false && $parsed->format('Y-m-d') === $date
            && $date <= CarbonImmutable::instance($referenceDate)->setTimezone('Asia/Manila')->toDateString();
    }

    public function dateFromEvidence(string $evidence, CarbonInterface $referenceDate): ?string
    {
        $evidence = trim(preg_replace('/\s+/', ' ', mb_strtolower($evidence)) ?? '');
        $evidence = preg_replace('/\b(\d{1,2})(?:st|nd|rd|th)\b/u', '$1', $evidence) ?? $evidence;
        $evidence = str_replace([',', ' of '], [' ', ' '], $evidence);
        $evidence = trim(preg_replace('/\s+/', ' ', $evidence) ?? '');
        $reference = CarbonImmutable::instance($referenceDate)->setTimezone('Asia/Manila');

        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $evidence) === 1) {
            return $this->validDate($evidence, $reference) ? $evidence : null;
        }

        $monthFirst = preg_match('/\A[a-z]+ \d{1,2}(?: \d{4})?\z/D', $evidence) === 1;
        $dayFirst = preg_match('/\A\d{1,2} [a-z]+(?: \d{4})?\z/D', $evidence) === 1;
        if (! $monthFirst && ! $dayFirst) {
            return null;
        }

        $hasYear = preg_match('/ \d{4}\z/D', $evidence) === 1;
        $years = $hasYear ? [null] : range($reference->year, max(1, $reference->year - 4));
        foreach ($years as $year) {
            $candidate = $year === null ? $evidence : $evidence.' '.$year;
            foreach ($monthFirst ? ['!F j Y', '!M j Y'] : ['!j F Y', '!j M Y'] as $format) {
                $parsed = DateTimeImmutable::createFromFormat($format, $candidate, new DateTimeZone('Asia/Manila'));
                if ($parsed !== false && DateTimeImmutable::getLastErrors() === false
                    && $this->validDate($parsed->format('Y-m-d'), $reference)) {
                    return $parsed->format('Y-m-d');
                }
            }
        }

        return null;
    }
}
