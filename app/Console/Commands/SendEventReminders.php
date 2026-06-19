<?php

namespace App\Console\Commands;

use App\Mail\EventReminder;
use App\Models\EventAttendee;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendEventReminders extends Command
{
    private const DAY_SECONDS = 24 * 60 * 60;

    protected $signature = 'events:send-reminders {--dry-run : Count matching reminders without sending email}';

    protected $description = 'Send 3-day and 24-hour reminder emails for event attendees.';

    public function handle(): int
    {
        $now = now('UTC')->timestamp;

        $threeDayCount = $this->sendWindow(
            reminderWindow: '3 days',
            fromTimestamp: $now + self::DAY_SECONDS,
            toTimestamp: $now + (3 * self::DAY_SECONDS),
            reminderColumn: 'three_day_reminder_sent_at',
        );

        $dayBeforeCount = $this->sendWindow(
            reminderWindow: '24 hours',
            fromTimestamp: $now,
            toTimestamp: $now + self::DAY_SECONDS,
            reminderColumn: 'day_before_reminder_sent_at',
        );

        $this->info("3-day reminders: {$threeDayCount}");
        $this->info("24-hour reminders: {$dayBeforeCount}");

        return self::SUCCESS;
    }

    private function sendWindow(
        string $reminderWindow,
        int $fromTimestamp,
        int $toTimestamp,
        string $reminderColumn,
    ): int {
        $sent = 0;
        $dryRun = (bool) $this->option('dry-run');

        EventAttendee::query()
            ->with('event')
            ->whereNull($reminderColumn)
            ->whereHas('event', function ($query) use ($fromTimestamp, $toTimestamp) {
                $query
                    ->where('status', '!=', 'cancelled')
                    ->whereBetween('created_time', [$fromTimestamp, $toTimestamp]);
            })
            ->orderBy('id')
            ->chunkById(100, function ($attendees) use ($dryRun, $reminderColumn, $reminderWindow, &$sent) {
                foreach ($attendees as $attendee) {
                    $sent++;

                    if ($dryRun) {
                        continue;
                    }

                    Mail::to($attendee->email)->send(new EventReminder($attendee, $reminderWindow));

                    $attendee->forceFill([
                        $reminderColumn => now(),
                    ])->save();
                }
            });

        return $sent;
    }
}
