<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the audits table in the central database', function () {
    expect(Schema::hasTable('audits'))->toBeTrue()
        ->and(Schema::hasColumns('audits', [
            'id', 'user_id', 'user_name', 'event', 'auditable_type',
            'auditable_id', 'old_values', 'new_values', 'created_at',
        ]))->toBeTrue()
        ->and(Schema::hasColumn('audits', 'updated_at'))->toBeFalse();
});

it('fills created_at automatically', function () {
    DB::table('audits')->insert([
        'event' => 'created', 'auditable_type' => 'Test', 'auditable_id' => 1,
    ]);

    expect(DB::table('audits')->where('auditable_type', 'Test')->value('created_at'))->not->toBeNull();
});

it('runs as a central migration', function () {
    expect(DB::table('migrations')
        ->where('migration', '2026_12_05_000004_create_audits_table')->exists())->toBeTrue();
});
