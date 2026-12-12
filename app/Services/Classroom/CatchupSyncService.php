<?php

namespace App\Services\Classroom;

use App\Models\AbsenteeCatchupItem;
use App\Models\AbsenteeCatchupPack;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\LectureNote;

class CatchupSyncService
{
    /**
     * When a LectureNote is published or updated, auto-create/append AbsenteeCatchupPack
     * and AbsenteeCatchupItem records for any students marked absent or half_day on that date.
     */
    public function syncForLectureNote(LectureNote $note): int
    {
        if (!$note->is_published) {
            return 0;
        }

        $dateStr = $note->lecture_date->toDateString();
        $session = AttendanceSession::where('tenant_id', $note->tenant_id)
            ->where('section_id', $note->section_id)
            ->whereDate('attendance_date', $dateStr)
            ->first();

        if (!$session) {
            return 0;
        }

        $absentRecords = AttendanceRecord::where('tenant_id', $note->tenant_id)
            ->where('attendance_session_id', $session->id)
            ->whereIn('status', ['absent', 'half_day'])
            ->get();

        $affectedPacks = 0;

        foreach ($absentRecords as $record) {
            $pack = $this->findOrCreatePack($note->tenant_id, $record->student_id, $record->id, $dateStr);
            $this->upsertNoteItem($pack, $note);
            $affectedPacks++;
        }

        return $affectedPacks;
    }

    /**
     * When an AttendanceSession is submitted/updated:
     * 1. Create/update catchup packs & items for absent/half_day students when notes exist.
     * 2. Clean up any 'unread' catchup packs if attendance was corrected to present/late/excused.
     */
    public function syncForAttendanceSession(AttendanceSession $session): int
    {
        $dateStr = $session->attendance_date->toDateString();

        // 1. Clean up unread packs for students no longer absent/half_day
        $presentRecords = AttendanceRecord::where('tenant_id', $session->tenant_id)
            ->where('attendance_session_id', $session->id)
            ->whereNotIn('status', ['absent', 'half_day'])
            ->get();

        if ($presentRecords->isNotEmpty()) {
            AbsenteeCatchupPack::where('tenant_id', $session->tenant_id)
                ->whereIn('student_id', $presentRecords->pluck('student_id'))
                ->whereDate('catchup_date', $dateStr)
                ->where('status', 'unread')
                ->delete();
        }

        // 2. Sync packs + items for absent & half_day students
        $notes = LectureNote::where('tenant_id', $session->tenant_id)
            ->where('section_id', $session->section_id)
            ->whereDate('lecture_date', $dateStr)
            ->where('is_published', true)
            ->get();

        if ($notes->isEmpty()) {
            return 0;
        }

        $absentRecords = AttendanceRecord::where('tenant_id', $session->tenant_id)
            ->where('attendance_session_id', $session->id)
            ->whereIn('status', ['absent', 'half_day'])
            ->get();

        $affectedPacks = 0;

        foreach ($absentRecords as $record) {
            $pack = $this->findOrCreatePack($session->tenant_id, $record->student_id, $record->id, $dateStr);
            foreach ($notes as $note) {
                $this->upsertNoteItem($pack, $note);
            }
            $affectedPacks++;
        }

        return $affectedPacks;
    }

    protected function findOrCreatePack(string $tenantId, string $studentId, string $attendanceRecordId, string $dateStr): AbsenteeCatchupPack
    {
        $pack = AbsenteeCatchupPack::where('tenant_id', $tenantId)
            ->where('student_id', $studentId)
            ->whereDate('catchup_date', $dateStr)
            ->first();

        if ($pack) {
            return $pack;
        }

        return AbsenteeCatchupPack::create([
            'tenant_id' => $tenantId,
            'student_id' => $studentId,
            'attendance_record_id' => $attendanceRecordId,
            'catchup_date' => $dateStr,
            'status' => 'unread',
        ]);
    }

    protected function upsertNoteItem(AbsenteeCatchupPack $pack, LectureNote $note): AbsenteeCatchupItem
    {
        $item = AbsenteeCatchupItem::where('catchup_pack_id', $pack->id)
            ->where('item_type', 'lecture_note')
            ->where('reference_id', $note->id)
            ->first();

        if ($item) {
            $item->update([
                'subject_id' => $note->subject_id,
                'title' => $note->topic_title,
            ]);
            return $item;
        }

        $item = AbsenteeCatchupItem::create([
            'tenant_id' => $pack->tenant_id,
            'catchup_pack_id' => $pack->id,
            'subject_id' => $note->subject_id,
            'item_type' => 'lecture_note',
            'reference_id' => $note->id,
            'title' => $note->topic_title,
            'is_acknowledged' => false,
        ]);

        // If pack was previously completed and a new item arrives, reopen to in_progress
        if ($pack->status === 'completed') {
            $pack->update([
                'status' => 'in_progress',
                'completed_at' => null,
            ]);
        }

        return $item;
    }
}
