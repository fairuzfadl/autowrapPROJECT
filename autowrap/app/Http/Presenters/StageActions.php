<?php

namespace App\Http\Presenters;

use App\Enums\Role;
use App\Enums\Stage;

/**
 * Aturan tampilan aksi per tahap untuk S6, S7, dan S11: tombol mana yang ditawarkan dan apa tulisannya.
 * Penegakan aturan yang sebenarnya tetap di QueueService dan BookingService; ini hanya cermin agar
 * tombol yang tidak berlaku tidak ditawarkan, atau tampil nonaktif dengan alasan tertulis.
 */
final class StageActions
{
    /** Tombol utama menulis hasilnya (04-UIUX-FLOW F5), bukan sekadar "Maju". */
    public static function advanceLabel(Stage $stage): ?string
    {
        return match ($stage) {
            Stage::Menunggu => 'Mulai kerjakan',
            Stage::Dikerjakan => 'Tandai QC',
            Stage::Qc => 'Tandai Selesai',
            Stage::Selesai => 'Tandai Diambil',
            Stage::Diambil, Stage::Batal => null,
        };
    }

    public static function canRollback(Stage $stage): bool
    {
        return $stage->previous() !== null;
    }

    public static function canCancel(Stage $stage): bool
    {
        return $stage === Stage::Menunggu;
    }

    public static function canReschedule(Stage $stage): bool
    {
        return $stage === Stage::Menunggu;
    }

    public static function canMoveArea(Stage $stage): bool
    {
        return in_array($stage, [Stage::Menunggu, Stage::Dikerjakan, Stage::Qc], true);
    }

    public static function canAssign(Stage $stage): bool
    {
        return in_array($stage, [Stage::Menunggu, Stage::Dikerjakan, Stage::Qc], true);
    }

    /**
     * Alasan tertulis mengapa aksi tidak tersedia, atau null bila tersedia (tombol nonaktif selalu dijelaskan).
     */
    public static function blockedReason(string $action, Stage $stage): ?string
    {
        return match ($action) {
            'cancel' => self::canCancel($stage) ? null : 'Hanya pesanan Menunggu yang dapat dibatalkan.',
            'reschedule' => self::canReschedule($stage) ? null : 'Jam hanya dapat diubah saat pesanan Menunggu.',
            'area' => self::canMoveArea($stage) ? null : 'Area hanya dapat dipindah saat pesanan Menunggu, Dikerjakan, atau QC.',
            'assign' => self::canAssign($stage) ? null : 'Teknisi tidak dapat diubah setelah pesanan Selesai, Diambil, atau Batal.',
            'rollback' => self::canRollback($stage)
                ? null
                : ($stage === Stage::Batal ? 'Pesanan yang dibatalkan tidak dapat dimundurkan.' : 'Pesanan masih di tahap Menunggu, tidak ada tahap sebelumnya.'),
            default => null,
        };
    }

    /**
     * Peringatan foto sesudah (UC-13): Teknisi menuju QC, atau Kasir menuju Selesai. Hanya pelaku yang memang boleh
     * melakukan langkah itu yang diperingatkan; selebihnya dibiarkan ditolak service dengan pesan 403-nya.
     * Hanya peringatan, tidak pernah memblokir.
     */
    public static function warnsAboutAfterPhoto(Stage $from, Role $actor, bool $hasAfterPhoto): bool
    {
        if ($hasAfterPhoto) {
            return false;
        }

        return ($actor === Role::Kasir && $from === Stage::Qc)
            || ($actor === Role::Teknisi && $from === Stage::Dikerjakan);
    }

    /** Contoh: "Foto sesudah belum diunggah. Tetap tandai Selesai?". */
    public static function afterPhotoQuestion(Stage $from): string
    {
        $target = $from->next();
        $label = $target === Stage::Qc ? 'QC' : ($target?->label() ?? 'tahap berikutnya');

        return 'Foto sesudah belum diunggah. Tetap tandai '.$label.'?';
    }
}
