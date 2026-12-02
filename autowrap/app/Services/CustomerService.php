<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Vehicle;
use InvalidArgumentException;

/**
 * M6 Pelanggan: pencarian/pembuatan otomatis pelanggan dan kendaraan (FR-14.2) serta anonimisasi (NFR-07).
 */
class CustomerService
{
    /**
     * Normalisasi nomor WhatsApp ke format Indonesia `62...` (hanya digit).
     * Contoh: "0812-3456-7890" -> "6281234567890", "+62 812 3456 7890" -> "6281234567890".
     */
    public static function normalizeWhatsapp(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', trim($raw)) ?? '';

        if ($digits === '') {
            throw new InvalidArgumentException('Nomor WhatsApp tidak boleh kosong.');
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }

    /**
     * Normalisasi plat nomor: huruf kapital, tanpa spasi berlebih di tepi/tengah.
     * Contoh: " d  1234  abc " -> "D 1234 ABC".
     */
    public static function normalizePlate(string $raw): string
    {
        $cleaned = preg_replace('/\s+/', ' ', strtoupper(trim($raw))) ?? '';

        if ($cleaned === '') {
            throw new InvalidArgumentException('Plat nomor tidak boleh kosong.');
        }

        return $cleaned;
    }

    /**
     * Cari atau buat pelanggan (berdasarkan WhatsApp ternormalisasi) dan kendaraan (berdasarkan plat).
     * Tidak membuat duplikat pelanggan maupun duplikat plat nomor (FR-14.2).
     *
     * @return array{customer: Customer, vehicle: Vehicle}
     */
    public function findOrCreate(
        string $name,
        string $whatsapp,
        string $plate,
        bool $consentData = false,
        bool $consentReminder = false,
    ): array {
        $normalizedWa = self::normalizeWhatsapp($whatsapp);
        $normalizedPlate = self::normalizePlate($plate);
        $trimmedName = trim($name);

        $customer = Customer::query()->where('whatsapp', $normalizedWa)->first();

        if ($customer === null) {
            $customer = Customer::query()->create([
                'name' => $trimmedName !== '' ? $trimmedName : 'Pelanggan',
                'whatsapp' => $normalizedWa,
                'consent_data' => $consentData,
                'consent_reminder' => $consentReminder,
            ]);
        } else {
            $updates = [];

            if ($trimmedName !== '' && $customer->deleted_at === null && $customer->name === 'Pelanggan') {
                $updates['name'] = $trimmedName;
            }

            if ($consentData && ! $customer->consent_data) {
                $updates['consent_data'] = true;
            }

            if ($consentReminder && ! $customer->consent_reminder) {
                $updates['consent_reminder'] = true;
            }

            if ($updates !== []) {
                $customer->update($updates);
            }
        }

        $vehicle = Vehicle::query()->where('plate_number', $normalizedPlate)->first();

        if ($vehicle === null) {
            $vehicle = Vehicle::query()->create([
                'customer_id' => $customer->id,
                'plate_number' => $normalizedPlate,
            ]);
        }

        return [
            'customer' => $customer,
            'vehicle' => $vehicle,
        ];
    }

    /**
     * Anonimisasi data pribadi pelanggan atas permintaan (NFR-07, UU PDP).
     */
    public function anonymize(Customer $customer): void
    {
        $customer->update([
            'name' => 'Dihapus',
            'whatsapp' => 'x'.$customer->id,
            'consent_data' => false,
            'consent_reminder' => false,
            'deleted_at' => now(),
        ]);
    }
}
