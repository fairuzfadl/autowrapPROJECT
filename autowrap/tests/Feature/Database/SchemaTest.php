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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks tabel: nama indeks => ['columns' => [...], 'unique' => bool].
 *
 * @return array<string, array{columns: list<string>, unique: bool}>
 */
function tableIndexes(string $table): array
{
    $indexes = [];

    foreach (DB::select("SHOW INDEX FROM `{$table}`") as $row) {
        $indexes[$row->Key_name]['unique'] = ((int) $row->Non_unique) === 0;
        $indexes[$row->Key_name]['columns'][(int) $row->Seq_in_index] = $row->Column_name;
    }

    foreach ($indexes as &$index) {
        ksort($index['columns']);
        $index['columns'] = array_values($index['columns']);
    }

    return $indexes;
}

function hasIndexOn(string $table, array $columns, ?bool $unique = null): bool
{
    foreach (tableIndexes($table) as $index) {
        if ($index['columns'] === $columns && ($unique === null || $index['unique'] === $unique)) {
            return true;
        }
    }

    return false;
}

function columnInfo(string $table, string $column): object
{
    return collect(DB::select("SHOW FULL COLUMNS FROM `{$table}`"))->firstWhere('Field', $column);
}

describe('23 tabel SDD 4.4', function () {
    it('membuat seluruh 23 tabel', function () {
        $tables = [
            'users', 'work_areas', 'business_settings', 'holidays', 'customers', 'vehicles',
            'services', 'service_prices', 'service_materials', 'materials', 'bookings',
            'booking_slots', 'booking_stage_logs', 'booking_photos', 'stock_movements',
            'invoices', 'payments', 'warranties', 'warranty_claims', 'reminders',
            'message_logs', 'subscription_packages', 'customer_subscriptions',
        ];

        expect($tables)->toHaveCount(23);

        foreach ($tables as $table) {
            expect(Schema::hasTable($table))->toBeTrue("tabel {$table} tidak ada");
        }
    });

    it('semua tabel memakai InnoDB', function () {
        $engines = DB::select(
            'SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ?',
            ['BASE TABLE']
        );

        foreach ($engines as $row) {
            expect([$row->name, $row->engine])->toBe([$row->name, 'InnoDB']);
        }
    });

    it('tetap mempertahankan tabel bawaan Laravel (sessions, cache, jobs, password_reset_tokens)', function () {
        foreach (['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'] as $table) {
            expect(Schema::hasTable($table))->toBeTrue("tabel {$table} tidak ada");
        }
    });
});

describe('kolom ENUM sama dengan enum PHP', function () {
    it('nilai ENUM basis data = nilai enum aplikasi', function (string $table, string $column, string $enum) {
        $type = columnInfo($table, $column)->Type; // enum('a','b',...)

        preg_match_all("/'([^']+)'/", $type, $matches);

        expect($matches[1])->toBe($enum::values());
    })->with([
        ['users', 'role', Role::class],
        ['service_prices', 'car_size', CarSize::class],
        ['bookings', 'car_size', CarSize::class],
        ['bookings', 'source', BookingSource::class],
        ['bookings', 'stage', Stage::class],
        ['booking_stage_logs', 'from_stage', Stage::class],
        ['booking_stage_logs', 'to_stage', Stage::class],
        ['booking_photos', 'type', PhotoType::class],
        ['stock_movements', 'type', StockMovementType::class],
        ['payments', 'method', PaymentMethod::class],
        ['payments', 'status', PaymentStatus::class],
        ['warranty_claims', 'status', ClaimStatus::class],
        ['reminders', 'status', ReminderStatus::class],
        ['message_logs', 'type', MessageType::class],
        ['message_logs', 'channel', MessageChannel::class],
    ]);
});

describe('tipe kolom dan kunci', function () {
    it('bookings: kode CHAR(14) UQ, token CHAR(32) UQ, harga DECIMAL(12,2)', function () {
        expect(columnInfo('bookings', 'booking_code')->Type)->toBe('char(14)')
            ->and(columnInfo('bookings', 'tracking_token')->Type)->toBe('char(32)')
            ->and(columnInfo('bookings', 'price')->Type)->toBe('decimal(12,2)')
            ->and(columnInfo('bookings', 'start_at')->Type)->toBe('datetime')
            ->and(columnInfo('bookings', 'end_at')->Type)->toBe('datetime')
            ->and(hasIndexOn('bookings', ['booking_code'], true))->toBeTrue()
            ->and(hasIndexOn('bookings', ['tracking_token'], true))->toBeTrue();
    });

    it('uang memakai DECIMAL(12,2)', function (string $table, string $column) {
        expect(columnInfo($table, $column)->Type)->toBe('decimal(12,2)');
    })->with([
        ['bookings', 'price'],
        ['service_prices', 'price'],
        ['invoices', 'total'],
        ['payments', 'amount'],
        ['subscription_packages', 'price'],
    ]);

    it('invoices.public_token CHAR(32) UNIQUE (keputusan S0 #7)', function () {
        expect(columnInfo('invoices', 'public_token')->Type)->toBe('char(32)')
            ->and(hasIndexOn('invoices', ['public_token'], true))->toBeTrue();
    });

    it('invoices dan warranties satu per pesanan (UQ booking_id)', function () {
        expect(hasIndexOn('invoices', ['booking_id'], true))->toBeTrue()
            ->and(hasIndexOn('warranties', ['booking_id'], true))->toBeTrue()
            ->and(hasIndexOn('invoices', ['invoice_number'], true))->toBeTrue();
    });

    it('business_settings: key VARCHAR(60) adalah PK', function () {
        expect(columnInfo('business_settings', 'key')->Type)->toBe('varchar(60)')
            ->and(columnInfo('business_settings', 'key')->Key)->toBe('PRI');
    });

    it('service_materials: PK komposit (service_id, material_id)', function () {
        expect(tableIndexes('service_materials')['PRIMARY']['columns'])->toBe(['service_id', 'material_id']);
    });

    it('service_prices: UQ (service_id, car_size)', function () {
        expect(hasIndexOn('service_prices', ['service_id', 'car_size'], true))->toBeTrue();
    });

    it('holidays.date UQ, customers.whatsapp UQ, vehicles.plate_number UQ, users.email UQ', function () {
        expect(hasIndexOn('holidays', ['date'], true))->toBeTrue()
            ->and(hasIndexOn('customers', ['whatsapp'], true))->toBeTrue()
            ->and(hasIndexOn('vehicles', ['plate_number'], true))->toBeTrue()
            ->and(hasIndexOn('users', ['email'], true))->toBeTrue();
    });

    it('customers.deleted_at boleh NULL', function () {
        expect(columnInfo('customers', 'deleted_at')->Null)->toBe('YES');
    });

    it('users: kolom password (bcrypt), role, is_active, remember_token', function () {
        foreach (['password', 'role', 'is_active', 'remember_token'] as $column) {
            expect(Schema::hasColumn('users', $column))->toBeTrue();
        }
        expect(Schema::hasColumn('users', 'password_hash'))->toBeFalse();
    });

    it('tidak ada branch_id (NFR-09 ditunda)', function () {
        foreach (['bookings', 'work_areas', 'users', 'customers'] as $table) {
            expect(Schema::hasColumn($table, 'branch_id'))->toBeFalse();
        }
    });
});

describe('indeks kinerja dan kapasitas', function () {
    it('bookings.start_at dan bookings.stage terindeks', function () {
        expect(hasIndexOn('bookings', ['start_at']))->toBeTrue()
            ->and(hasIndexOn('bookings', ['stage']))->toBeTrue();
    });

    it('booking_slots: UQ (work_area_id, slot_start) dan indeks slot_start', function () {
        expect(hasIndexOn('booking_slots', ['work_area_id', 'slot_start'], true))->toBeTrue()
            ->and(hasIndexOn('booking_slots', ['slot_start']))->toBeTrue();
    });

    it('booking_slots.booking_id berelasi ON DELETE CASCADE', function () {
        $rule = DB::selectOne(
            'SELECT DELETE_RULE AS delete_rule FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME = ?',
            ['booking_slots', 'bookings']
        );

        expect($rule->delete_rule)->toBe('CASCADE');
    });
});

describe('stock_movements (keputusan S0 #1)', function () {
    it('tidak ada UQ tiga kolom (booking_id, material_id, type)', function () {
        $uniqueColumnSets = collect(tableIndexes('stock_movements'))
            ->filter(fn (array $index) => $index['unique'])
            ->map(fn (array $index) => $index['columns'])
            ->values()
            ->all();

        expect($uniqueColumnSets)->not->toContain(['booking_id', 'material_id', 'type'])
            ->and($uniqueColumnSets)->toContain(['active_out_key']);
    });

    it('active_out_key adalah kolom STORED GENERATED dengan UNIQUE', function () {
        $column = columnInfo('stock_movements', 'active_out_key');

        expect($column->Extra)->toContain('STORED GENERATED')
            ->and($column->Type)->toBe('varchar(50)')
            ->and(hasIndexOn('stock_movements', ['active_out_key'], true))->toBeTrue();
    });

    it('reversed_at DATETIME NULL dan hanya created_at (tanpa updated_at)', function () {
        expect(columnInfo('stock_movements', 'reversed_at')->Type)->toBe('datetime')
            ->and(columnInfo('stock_movements', 'reversed_at')->Null)->toBe('YES')
            ->and(Schema::hasColumn('stock_movements', 'created_at'))->toBeTrue()
            ->and(Schema::hasColumn('stock_movements', 'updated_at'))->toBeFalse();
    });
});
