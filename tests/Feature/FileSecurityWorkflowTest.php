<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\FileRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FileSecurityWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Pengguna', string $clearance = 'Terbuka', string $name = 'Test User'): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create([
            'name' => $name,
            'staff_no' => 'T' . str_pad((string) $sequence, 5, '0', STR_PAD_LEFT),
            'email' => 'test' . $sequence . '@example.test',
            'password' => null,
            'role' => $role,
            'clearance_level' => $clearance,
            'is_active' => true,
        ]);
    }

    private function makeFile(User $creator, string $clearance = 'Terbuka', array $overrides = []): FileRecord
    {
        return FileRecord::create(array_merge([
            'kategori' => 'umum',
            'no_fail' => 'TEST/100/1',
            'jilid_no' => 1,
            'tajuk' => 'Fail Ujian',
            'peringkat_fail' => $clearance,
            'created_by' => $creator->id,
            'status_jilid' => 'Aktif',
            'status_fail' => 'Aktif',
            'status_pinjaman' => 'Tersedia',
            'last_activity_at' => now(),
        ], $overrides));
    }

    public function test_file_listing_enforces_clearance_on_the_server(): void
    {
        $creator = $this->makeUser('Pentadbir', 'Rahsia Besar');
        $this->makeFile($creator, 'Terbuka', ['no_fail' => 'TEST/OPEN']);
        $this->makeFile($creator, 'Terhad', ['no_fail' => 'TEST/LIMITED']);
        $this->makeFile($creator, 'Sulit', ['no_fail' => 'TEST/SECRET']);

        $user = $this->makeUser('Pengguna', 'Terhad');
        Sanctum::actingAs($user);

        $this->getJson('/api/files')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['no_fail' => 'TEST/SECRET']);
    }

    public function test_penyelaras_can_submit_a_borrowing_request_but_cannot_approve_it(): void
    {
        $creator = $this->makeUser('Pentadbir', 'Rahsia Besar');
        $file = $this->makeFile($creator);
        $coordinator = $this->makeUser('Penyelaras', 'Terbuka');

        Sanctum::actingAs($coordinator);
        $response = $this->postJson('/api/applications/pinjaman', [
            'file_id' => $file->id,
        ])->assertCreated();

        $applicationId = $response->json('data.id');
        $this->postJson('/api/applications/' . $applicationId . '/approve')
            ->assertForbidden();

        $this->assertDatabaseHas('applications', [
            'id' => $applicationId,
            'status' => 'Menunggu Pengesahan',
        ]);
        $this->assertDatabaseHas('files', [
            'id' => $file->id,
            'status_pinjaman' => 'Tersedia',
        ]);

        $admin = $this->makeUser('Pentadbir', 'Rahsia Besar');
        Sanctum::actingAs($admin);
        $this->postJson('/api/applications/' . $applicationId . '/approve')->assertOk();

        $this->assertDatabaseHas('files', [
            'id' => $file->id,
            'status_pinjaman' => 'Dipinjam',
            'peminjam_id' => $coordinator->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'file',
            'entity_id' => $file->id,
            'action' => 'permohonan_diluluskan',
        ]);
    }

    public function test_only_the_recorded_borrower_can_submit_a_return_request(): void
    {
        $creator = $this->makeUser('Pentadbir', 'Rahsia Besar');
        $borrower = $this->makeUser('Pengguna', 'Terbuka', 'Actual Borrower');
        $otherUser = $this->makeUser('Penyelaras', 'Terbuka', 'Other User');
        $file = $this->makeFile($creator, 'Terbuka', [
            'status_pinjaman' => 'Dipinjam',
            'peminjam' => $borrower->name,
            'peminjam_id' => $borrower->id,
            'tarikh_pinjam' => now(),
        ]);

        Sanctum::actingAs($otherUser);
        $this->postJson('/api/applications/pemulangan', [
            'file_id' => $file->id,
        ])->assertForbidden();

        Sanctum::actingAs($borrower);
        $this->postJson('/api/applications/pemulangan', [
            'file_id' => $file->id,
        ])->assertCreated();
    }

    public function test_non_administrators_cannot_access_user_administration(): void
    {
        $user = $this->makeUser('Penyelaras', 'Terbuka');
        Sanctum::actingAs($user);

        $this->getJson('/api/users')->assertForbidden();
    }
    public function test_only_latest_jilid_can_be_borrowed(): void
    {
        $creator = $this->makeUser('Pentadbir', 'Rahsia Besar');
        $root = $this->makeFile($creator, 'Terbuka', [
            'no_fail' => 'TEST/200/1',
            'status_jilid' => 'Tidak Aktif',
        ]);
        $latest = $this->makeFile($creator, 'Terbuka', [
            'parent_file_id' => $root->id,
            'no_fail' => 'TEST/200/2',
            'jilid_no' => 2,
        ]);
        $user = $this->makeUser('Pengguna', 'Terbuka');

        Sanctum::actingAs($user);
        $this->postJson('/api/applications/pinjaman', [
            'file_id' => $root->id,
        ])->assertUnprocessable();

        $this->postJson('/api/applications/pinjaman', [
            'file_id' => $latest->id,
        ])->assertCreated();
    }

    public function test_approved_new_jilid_is_created_automatically_and_old_jilid_is_retained(): void
    {
        $admin = $this->makeUser('Pentadbir', 'Rahsia Besar');
        $applicant = $this->makeUser('Pengguna', 'Terbuka');
        $root = $this->makeFile($admin, 'Terbuka', ['no_fail' => 'TEST/300/1']);

        $application = Application::create([
            'no_permohonan' => 'TEST-JILID-001',
            'pemohon_id' => $applicant->id,
            'jenis_permohonan' => 'pembukaan-jilid',
            'kategori_fail' => 'umum',
            'file_id' => $root->id,
            'maklumat_permohonan' => ['catatan' => 'Sambungan jilid'],
            'status' => 'Menunggu Pengesahan',
            'submitted_at' => now(),
        ]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/applications/' . $application->id . '/approve')
            ->assertOk();

        $this->assertDatabaseHas('files', [
            'id' => $root->id,
            'status_jilid' => 'Tidak Aktif',
        ]);
        $this->assertDatabaseHas('files', [
            'parent_file_id' => $root->id,
            'jilid_no' => 2,
            'no_fail' => 'TEST/300/2',
            'status_jilid' => 'Aktif',
        ]);
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'Diluluskan',
        ]);
    }

    public function test_closed_file_cannot_be_reactivated_by_a_borrowing_request(): void
    {
        $creator = $this->makeUser('Pentadbir', 'Rahsia Besar');
        $file = $this->makeFile($creator, 'Terbuka', [
            'status_jilid' => 'Tidak Aktif',
            'status_fail' => 'Ditutup',
        ]);
        $user = $this->makeUser('Pengguna', 'Terbuka');

        Sanctum::actingAs($user);
        $this->postJson('/api/applications/pinjaman', [
            'file_id' => $file->id,
        ])->assertUnprocessable();
    }

    public function test_approved_borrowing_reactivates_an_inactive_file(): void
    {
        $creator = $this->makeUser('Pentadbir', 'Rahsia Besar');
        $file = $this->makeFile($creator, 'Terbuka', [
            'status_jilid' => 'Tidak Aktif',
            'status_fail' => 'Tidak Aktif',
        ]);
        $applicant = $this->makeUser('Pengguna', 'Terbuka');
        $admin = $this->makeUser('Pentadbir', 'Rahsia Besar');

        Sanctum::actingAs($applicant);
        $response = $this->postJson('/api/applications/pinjaman', [
            'file_id' => $file->id,
        ])->assertCreated();

        Sanctum::actingAs($admin);
        $this->postJson('/api/applications/' . $response->json('data.id') . '/approve')
            ->assertOk();

        $this->assertDatabaseHas('files', [
            'id' => $file->id,
            'status_fail' => 'Aktif',
            'status_jilid' => 'Aktif',
            'status_pinjaman' => 'Dipinjam',
            'peminjam_id' => $applicant->id,
        ]);
    }

    public function test_rejected_borrowing_request_does_not_change_file_state(): void
    {
        $creator = $this->makeUser('Pentadbir', 'Rahsia Besar');
        $file = $this->makeFile($creator);
        $applicant = $this->makeUser('Pengguna', 'Terbuka');
        $admin = $this->makeUser('Pentadbir', 'Rahsia Besar');

        Sanctum::actingAs($applicant);
        $response = $this->postJson('/api/applications/pinjaman', [
            'file_id' => $file->id,
        ])->assertCreated();
        $applicationId = $response->json('data.id');

        Sanctum::actingAs($admin);
        $this->postJson('/api/applications/' . $applicationId . '/reject', [
            'catatan_pelulus' => 'Tidak diluluskan untuk ujian.',
        ])->assertOk();

        $this->assertDatabaseHas('files', [
            'id' => $file->id,
            'status_pinjaman' => 'Tersedia',
        ]);
        $this->assertDatabaseHas('applications', [
            'id' => $applicationId,
            'status' => 'Ditolak',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'file',
            'entity_id' => $file->id,
            'action' => 'permohonan_ditolak',
        ]);
    }

}
