<?php

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\ClaimStatus;
use App\Enums\MessageChannel;
use App\Enums\MessageType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PhotoType;
use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Enums\Stage;
use App\Enums\StockMovementType;

describe('nilai enum sesuai SDD 4.3', function () {
    it('memiliki nilai persis seperti kamus data', function (string $enum, array $expected) {
        expect($enum::values())->toBe($expected);
    })->with([
        [CarSize::class, ['kecil', 'sedang', 'besar']],
        [Stage::class, ['menunggu', 'dikerjakan', 'qc', 'selesai', 'diambil', 'batal']],
        [Role::class, ['pemilik', 'kasir', 'teknisi']],
        [PaymentMethod::class, ['tunai', 'qris', 'transfer', 'dp']],
        [PaymentStatus::class, ['menunggu', 'berhasil', 'gagal']],
        [ReminderStatus::class, ['menunggu', 'terkirim', 'dilewati']],
        [ClaimStatus::class, ['baru', 'diproses', 'selesai']],
        [StockMovementType::class, ['masuk', 'keluar', 'kembali']],
        [PhotoType::class, ['sebelum', 'sesudah']],
        [BookingSource::class, ['online', 'walkin']],
        [MessageType::class, ['selesai', 'pengingat']],
        [MessageChannel::class, ['tautan', 'api']],
    ]);

    it('setiap kasus punya label tidak kosong dan options() memuat semua nilai', function (string $enum) {
        foreach ($enum::cases() as $case) {
            expect($case->label())->toBeString()->not->toBe('');
        }

        expect(array_keys($enum::options()))->toBe($enum::values());
    })->with([
        CarSize::class, Stage::class, Role::class, PaymentMethod::class, PaymentStatus::class,
        ReminderStatus::class, ClaimStatus::class, StockMovementType::class, PhotoType::class,
        BookingSource::class, MessageType::class, MessageChannel::class,
    ]);
});

describe('CarSize', function () {
    it('label() sesuai UI', function () {
        expect(CarSize::Kecil->label())->toBe('Kecil')
            ->and(CarSize::Sedang->label())->toBe('Sedang')
            ->and(CarSize::Besar->label())->toBe('Besar (SUV)');
    });
});

describe('Stage', function () {
    it('label() sesuai UI/UX', function () {
        expect(Stage::Menunggu->label())->toBe('Menunggu')
            ->and(Stage::Dikerjakan->label())->toBe('Dikerjakan')
            ->and(Stage::Qc->label())->toBe('Pemeriksaan akhir (QC)')
            ->and(Stage::Selesai->label())->toBe('Selesai')
            ->and(Stage::Diambil->label())->toBe('Diambil')
            ->and(Stage::Batal->label())->toBe('Batal');
    });

    it('flow() berurutan tanpa Batal', function () {
        expect(Stage::flow())->toBe([
            Stage::Menunggu, Stage::Dikerjakan, Stage::Qc, Stage::Selesai, Stage::Diambil,
        ]);
    });

    it('next() maju satu langkah dan null di ujung serta untuk Batal', function () {
        expect(Stage::Menunggu->next())->toBe(Stage::Dikerjakan)
            ->and(Stage::Dikerjakan->next())->toBe(Stage::Qc)
            ->and(Stage::Qc->next())->toBe(Stage::Selesai)
            ->and(Stage::Selesai->next())->toBe(Stage::Diambil)
            ->and(Stage::Diambil->next())->toBeNull()
            ->and(Stage::Batal->next())->toBeNull();
    });

    it('previous() mundur satu langkah dan null di awal serta untuk Batal', function () {
        expect(Stage::Diambil->previous())->toBe(Stage::Selesai)
            ->and(Stage::Selesai->previous())->toBe(Stage::Qc)
            ->and(Stage::Qc->previous())->toBe(Stage::Dikerjakan)
            ->and(Stage::Dikerjakan->previous())->toBe(Stage::Menunggu)
            ->and(Stage::Menunggu->previous())->toBeNull()
            ->and(Stage::Batal->previous())->toBeNull();
    });

    it('isOpen() benar hanya untuk Menunggu, Dikerjakan, QC', function () {
        expect(Stage::Menunggu->isOpen())->toBeTrue()
            ->and(Stage::Dikerjakan->isOpen())->toBeTrue()
            ->and(Stage::Qc->isOpen())->toBeTrue()
            ->and(Stage::Selesai->isOpen())->toBeFalse()
            ->and(Stage::Diambil->isOpen())->toBeFalse()
            ->and(Stage::Batal->isOpen())->toBeFalse();
    });
});

describe('Role', function () {
    it('homeRoute() sesuai SDD 3.8', function () {
        expect(Role::Kasir->homeRoute())->toBe('/kasir/antrean')
            ->and(Role::Teknisi->homeRoute())->toBe('/teknisi/tugas')
            ->and(Role::Pemilik->homeRoute())->toBe('/pemilik/laporan');
    });

    it('label() berbahasa Indonesia', function () {
        expect(Role::Pemilik->label())->toBe('Pemilik')
            ->and(Role::Kasir->label())->toBe('Kasir')
            ->and(Role::Teknisi->label())->toBe('Teknisi');
    });
});
