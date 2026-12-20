<?php

namespace App\Actions\Sessions;

use App\Enums\SessionStatus;
use App\Models\SessionParticipant;
use App\Models\TestingSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Paper sheets for result entry. On the day, results go on paper: a few athletes per sheet,
 * in whatever order they lined up. A sheet here lists the same athletes in the same order
 * (column 1, 2, 3…), so entry follows the paper one sheet at a time.
 *
 * Sheets are numbered 1, 2, 3… with no gaps; an athlete is on at most one. Only the order is
 * stored (session_participants.sheet / sheet_position) — results never change here. Any tester
 * who may enter results arranges sheets, while the session is in progress.
 */
class ArrangeSheets
{
    /** The most athletes one sheet may hold. */
    public const MAX_PER_SHEET = 10;

    /**
     * Puts these participants, in this order, on sheet $sheet (or on a new last sheet when null).
     * Anyone already on that sheet and not listed comes off it; anyone listed who was on another
     * sheet moves here.
     *
     * @param  list<int>  $participantIds  in paper order
     * @return int the sheet's number
     */
    public function save(User $user, TestingSession $session, ?int $sheet, array $participantIds): int
    {
        Gate::forUser($user)->authorize('update', $session);

        $ids = array_values(array_map('intval', $participantIds));

        if ($ids === []) {
            throw ValidationException::withMessages(['picked' => __('Pick at least one athlete for this sheet.')]);
        }

        if (count($ids) > self::MAX_PER_SHEET) {
            throw ValidationException::withMessages(['picked' => __('A sheet holds at most :max athletes. Start another sheet for the rest.', ['max' => self::MAX_PER_SHEET])]);
        }

        if (count(array_unique($ids)) !== count($ids)) {
            throw ValidationException::withMessages(['picked' => __('An athlete can only be in one column of a sheet.')]);
        }

        return DB::transaction(function () use ($session, $sheet, $ids): int {
            $session = $this->lockOpen($session);

            $participants = SessionParticipant::query()
                ->where('testing_session_id', $session->id)
                ->whereNull('archived_at')
                ->whereIn('id', $ids)
                ->get()
                ->keyBy('id');

            if ($participants->count() !== count($ids)) {
                throw ValidationException::withMessages(['picked' => __('Only athletes in this session can go on its sheets.')]);
            }

            $last = (int) SessionParticipant::query()->where('testing_session_id', $session->id)->max('sheet');

            if ($sheet === null) {
                $sheet = $last + 1;
            } elseif ($sheet < 1 || $sheet > $last) {
                throw ValidationException::withMessages(['picked' => __('That sheet no longer exists. Reload the page.')]);
            }

            // Free the sheet's slots and the athletes being placed, then fill the slots in order.
            $moved = $participants->pluck('sheet')->filter()->unique()->reject(fn ($number) => $number === $sheet);

            SessionParticipant::query()
                ->where('testing_session_id', $session->id)
                ->where(fn ($query) => $query->where('sheet', $sheet)->orWhereIn('id', $ids))
                ->update(['sheet' => null, 'sheet_position' => null]);

            foreach ($ids as $index => $id) {
                SessionParticipant::query()->whereKey($id)->update(['sheet' => $sheet, 'sheet_position' => $index + 1]);
            }

            // Sheets that lost an athlete close up their columns; an emptied sheet goes. Highest
            // first, so removing one never shifts the number of another still to do.
            $emptiedBelow = 0;

            foreach ($moved->sortDesc() as $number) {
                if ($this->compact($session, (int) $number) && $number < $sheet) {
                    $emptiedBelow++;
                }
            }

            return $sheet - $emptiedBelow;
        });
    }

    /**
     * Takes a sheet away. Its athletes stay in the session, on no sheet; later sheets move up a
     * number. Results are untouched.
     */
    public function remove(User $user, TestingSession $session, int $sheet): void
    {
        Gate::forUser($user)->authorize('update', $session);

        DB::transaction(function () use ($session, $sheet): void {
            $session = $this->lockOpen($session);

            SessionParticipant::query()
                ->where('testing_session_id', $session->id)
                ->where('sheet', $sheet)
                ->update(['sheet' => null, 'sheet_position' => null]);

            $this->renumberAfter($session, $sheet);
        });
    }

    private function lockOpen(TestingSession $session): TestingSession
    {
        $session = TestingSession::query()->lockForUpdate()->findOrFail($session->id);

        if ($session->status === SessionStatus::Finalised) {
            throw ValidationException::withMessages(['picked' => __('This session is finalised: its sheets can no longer be changed.')]);
        }

        return $session;
    }

    /**
     * Closes the gaps in one sheet's columns; removes the sheet if nobody is left on it.
     *
     * @return bool whether the sheet was emptied and removed
     */
    private function compact(TestingSession $session, int $sheet): bool
    {
        $rows = SessionParticipant::query()
            ->where('testing_session_id', $session->id)
            ->where('sheet', $sheet)
            ->orderBy('sheet_position')
            ->get(['id', 'sheet_position']);

        if ($rows->isEmpty()) {
            $this->renumberAfter($session, $sheet);

            return true;
        }

        // Ascending, so each row moves into a slot that is already free.
        foreach ($rows->values() as $index => $row) {
            if ($row->sheet_position !== $index + 1) {
                SessionParticipant::query()->whereKey($row->id)->update(['sheet_position' => $index + 1]);
            }
        }

        return false;
    }

    /** Sheets after $sheet each move up one number, lowest first so no slot is ever taken twice. */
    private function renumberAfter(TestingSession $session, int $sheet): void
    {
        $later = SessionParticipant::query()
            ->where('testing_session_id', $session->id)
            ->where('sheet', '>', $sheet)
            ->orderBy('sheet')
            ->orderBy('sheet_position')
            ->get(['id', 'sheet']);

        foreach ($later as $row) {
            SessionParticipant::query()->whereKey($row->id)->update(['sheet' => $row->sheet - 1]);
        }
    }
}
