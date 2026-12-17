<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\LegacySopTestCase;

class LegacySopNumberingControllerTest extends LegacySopTestCase
{
    public function test_preview_uses_the_saved_counter_and_skips_an_occupied_number(): void
    {
        $this->authenticateSuperAdmin();
        $creator = auth('web')->id();
        DB::table('sop_number_sequences')->insert(['prefix' => 'KM_ICT_', 'last_number' => 10]);
        DB::table('sops')->insert([
            ['id' => (string) Str::uuid(), 'number' => 'KM_ICT_011', 'organization_id' => 'ICT', 'created_by' => $creator],
            ['id' => (string) Str::uuid(), 'number' => 'KM_ICT_015', 'organization_id' => 'ICT', 'created_by' => $creator],
        ]);

        $this->withSession(['locale' => 'id'])->get(route('administrasi.aturan-penomoran', ['unit' => 'ICT']))
            ->assertOk()
            ->assertSeeText('Nomor SOP baru diberikan saat pengajuan.')
            ->assertSeeTextInOrder(['Nomor terakhir', 'KM_ICT_015', 'Perkiraan nomor berikutnya', 'KM_ICT_012']);
        $this->assertDatabaseHas('sop_number_sequences', ['prefix' => 'KM_ICT_', 'last_number' => 10]);
    }
}
