<?php

namespace Tests\Feature\Approval;

use App\Http\Requests\UploadBastDiropsSignedDocumentRequest;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BastDiropsUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_pkm_can_upload_the_final_pdf_for_either_termin(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);

        foreach (['admin' => $admin, 'pkm' => $pkm] as $panel => $user) {
            foreach (['termin_1', 'termin_2'] as $termin) {
                $bast = $this->makeBast($pkm, strtoupper($panel).'-'.$termin, $termin);
                $signature = $bast->signatures()->sole();
                $signature->update(['token_expires_at' => now()->subDay()]);
                $file = UploadedFile::fake()->create('final.pdf', 12, 'application/pdf');

                $this->actingAs($user)
                    ->post(route($panel.'.lhpp.dirops-document.upload', $bast->id), ['signed_document' => $file], ['Accept' => 'application/json'])
                    ->assertOk()
                    ->assertJsonStructure(['message']);

                $signature->refresh();
                $this->assertSame(LhppBastSignature::STATUS_SIGNED, $signature->status);
                $this->assertSame(LhppBast::APPROVAL_APPROVED, $bast->fresh()->approval_status);
                $this->assertSame('final.pdf', $signature->signed_document_original_name);
                $this->assertSame('application/pdf', $signature->signed_document_mime_type);
                Storage::disk('local')->assertExists($signature->signed_document_path);
                Storage::disk('public')->assertMissing($signature->signed_document_path);

                $this->post(route($panel.'.lhpp.dirops-document.upload', $bast->id), [
                    'signed_document' => UploadedFile::fake()->create('another.pdf', 12, 'application/pdf'),
                ], ['Accept' => 'application/json'])->assertUnprocessable();
                $this->assertSame($signature->signed_document_path, $signature->fresh()->signed_document_path);
            }
        }
    }

    public function test_pkm_native_validation_error_stays_with_the_submitted_document(): void
    {
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
        $target = $this->makeBast($pkm, 'FIRST');
        $other = $this->makeBast($pkm, 'SECOND');
        $index = route('pkm.lhpp.index');
        $bag = UploadBastDiropsSignedDocumentRequest::errorBagFor($target->id);

        $this->actingAs($pkm)
            ->from($index)
            ->post(route('pkm.lhpp.dirops-document.upload', $target->id))
            ->assertRedirect($index)
            ->assertSessionHasErrorsIn($bag, 'signed_document')
            ->assertSessionDoesntHaveErrors('signed_document', null, UploadBastDiropsSignedDocumentRequest::errorBagFor($other->id));

        $response = $this->get($index)
            ->assertOk()
            ->assertSee('action="'.route('pkm.lhpp.dirops-document.upload', $target->id).'"', false)
            ->assertSee('action="'.route('pkm.lhpp.dirops-document.upload', $other->id).'"', false);

        $this->assertSame(1, substr_count((string) $response->getContent(), '>Pilih file terlebih dahulu.</p>'));
    }

    public function test_admin_native_upload_redirects_to_the_admin_bast_list(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $bast = $this->makeBast($admin, 'NATIVE');

        $this->actingAs($admin)
            ->get(route('admin.lhpp.index'))
            ->assertOk()
            ->assertSee('action="'.route('admin.lhpp.dirops-document.upload', $bast->id).'"', false);

        $this->post(route('admin.lhpp.dirops-document.upload', $bast->id), [
            'signed_document' => UploadedFile::fake()->create('final.pdf', 12, 'application/pdf'),
        ])->assertRedirect(route('admin.lhpp.index'));
    }

    public function test_upload_enforces_panel_access_pdf_validation_and_the_active_dirops_step(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $restrictedAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'admin_role' => User::ADMIN_ROLE_ADMIN]);
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
        $bast = $this->makeBast($pkm, 'GUARDS');
        $adminUpload = route('admin.lhpp.dirops-document.upload', $bast->id);
        $pkmUpload = route('pkm.lhpp.dirops-document.upload', $bast->id);

        $this->actingAs($pkm)->postJson($adminUpload)->assertForbidden();
        $this->actingAs($restrictedAdmin)->postJson($pkmUpload)->assertForbidden();
        $this->postJson($adminUpload)->assertForbidden();

        $this->actingAs($admin)
            ->post($adminUpload, ['signed_document' => UploadedFile::fake()->create('final.txt', 12, 'text/plain')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('signed_document');

        $this->post($adminUpload, ['signed_document' => UploadedFile::fake()->create('final.pdf', 10241, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('signed_document');

        $bast->signatures()->update(['role_key' => 'gm_pengendali']);
        $this->post($adminUpload, ['signed_document' => UploadedFile::fake()->create('final.pdf', 12, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('signed_document');

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    private function makeBast(User $creator, string $suffix, string $termin = 'termin_1'): LhppBast
    {
        $order = Order::query()->create([
            'nomor_order' => 'BAST-DIROPS-'.$suffix,
            'nama_pekerjaan' => 'Pengujian upload final BAST',
            'unit_kerja' => 'Workshop',
            'seksi' => 'Machine Workshop',
            'deskripsi' => 'Pengujian upload final BAST',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => now()->toDateString(),
            'target_selesai' => now()->addDay()->toDateString(),
            'created_by' => $creator->id,
        ]);

        $bast = LhppBast::query()->create([
            'order_id' => $order->id,
            'nomor_order' => $order->nomor_order,
            'termin_type' => $termin,
            'deskripsi_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'tanggal_bast' => now()->toDateString(),
            'approval_threshold' => 'over_250',
            'approval_flow' => ['DIROPS'],
            'approval_status' => LhppBast::APPROVAL_IN_REVIEW,
            'quality_control_status' => 'approved',
            'created_by' => $creator->id,
        ]);

        $bast->signatures()->create([
            'role_key' => 'dirops',
            'role_label' => 'DIROPS',
            'step_order' => 1,
            'signer_user_id' => $creator->id,
            'status' => LhppBastSignature::STATUS_PENDING,
        ]);

        return $bast;
    }
}
