<?php

namespace App\Services;

use App\Models\EventLog;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use InvalidArgumentException;

class PeriodLockService
{
    public const SETTING_KEY = 'books_locked_until';

    /**
     * Return the configured lock date (YYYY-MM-DD), or null if books are unlocked.
     */
    public function getLockDate(): ?string
    {
        $raw = trim((string) Setting::get(self::SETTING_KEY, ''));
        if ($raw === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return null;
        }

        return $raw;
    }

    /**
     * Check whether a given date falls on or before the configured lock date.
     */
    public function isLocked(?string $date): bool
    {
        $lockDate = $this->getLockDate();
        if ($lockDate === null) {
            return false;
        }

        $target = trim((string) $date);
        if ($target === '') {
            return false;
        }

        $normalized = Carbon::parse($target)->toDateString();

        return $normalized <= $lockDate;
    }

    /**
     * Throw an InvalidArgumentException if the target date is locked.
     *
     * @throws InvalidArgumentException
     */
    public function assertNotLocked(?string $date, string $actionLabel = 'modify records'): void
    {
        $lockDate = $this->getLockDate();
        if ($lockDate === null) {
            return;
        }

        $target = trim((string) $date);
        if ($target === '') {
            return;
        }

        $normalized = Carbon::parse($target)->toDateString();
        if ($normalized <= $lockDate) {
            throw new InvalidArgumentException(sprintf(
                'Accounting period is locked up to %s. Cannot %s dated %s. Unlock the period in Settings -> Financial Settings if a revision is required.',
                $lockDate,
                $actionLabel,
                $normalized
            ));
        }
    }

    /**
     * Set or clear the period lock date and record an audit log entry.
     *
     * @throws InvalidArgumentException
     */
    public function setLockDate(?string $date, ?User $actor = null): ?string
    {
        $trimmed = trim((string) ($date ?? ''));
        if ($trimmed === '') {
            Setting::set(self::SETTING_KEY, '');
            EventLog::record(
                'system',
                'warning',
                'system.period_lock',
                'Accounting period lock cleared (books unlocked).',
                'setting',
                null,
                self::SETTING_KEY,
                ['books_locked_until' => null],
                $actor?->id
            );

            return null;
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            throw new InvalidArgumentException('Lock date must be formatted as YYYY-MM-DD.');
        }

        $parsed = Carbon::createFromFormat('Y-m-d', $trimmed)->toDateString();
        Setting::set(self::SETTING_KEY, $parsed);

        EventLog::record(
            'system',
            'info',
            'system.period_lock',
            "Accounting period locked up to {$parsed}.",
            'setting',
            null,
            self::SETTING_KEY,
            ['books_locked_until' => $parsed],
            $actor?->id
        );

        return $parsed;
    }
}
