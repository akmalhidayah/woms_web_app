<?php

namespace Tests\Feature\Approval;

use App\Jobs\Approvals\SendBulkApprovalReminderJob;
use App\Models\Hpp;
use App\Models\HppSignature;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\Order;
use App\Models\User;
use App\Notifications\ApprovalRequestedNotification;
use App\Services\Approvals\ApprovalNotificationService;
use App\Services\Approvals\PkmBulkResendCooldownService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BulkApprovalEmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_resend_all_valid_active_hpp_approvals(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $activeApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $expiredApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $diropsApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $draftApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);

        $this->hppSignature($this->hpp($admin, 'ACTIVE-HPP', Hpp::STATUS_IN_REVIEW), $activeApprover, 'active-hpp-token');
        $this->hppSignature($this->hpp($admin, 'EXPIRED-HPP', Hpp::STATUS_IN_REVIEW), $expiredApprover, 'expired-hpp-token', expiresAt: now()->subMinute());
        $this->hppSignature($this->hpp($admin, 'DIROPS-HPP', Hpp::STATUS_IN_REVIEW), $diropsApprover, 'dirops-hpp-token', roleKey: 'dirops');
        $this->hppSignature($this->hpp($admin, 'DRAFT-HPP', Hpp::STATUS_DRAFT), $draftApprover, 'draft-hpp-token');

        $this->actingAs($admin)
            ->post(route('admin.hpp.approval.resend-all'))
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, '1 email berhasil dikirim'));

        Notification::assertSentTo($activeApprover, ApprovalRequestedNotification::class);
        Notification::assertNotSentTo($expiredApprover, ApprovalRequestedNotification::class);
        Notification::assertNotSentTo($diropsApprover, ApprovalRequestedNotification::class);
        Notification::assertNotSentTo($draftApprover, ApprovalRequestedNotification::class);
    }

    public function test_admin_bast_bulk_resend_includes_active_termin_one_and_termin_two(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $terminOneApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $terminTwoApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $order = $this->order($admin, 'ACTIVE-BAST');
        $terminOne = $this->bast($admin, $order, 'termin_1');
        $terminTwo = $this->bast($admin, $order, 'termin_2', $terminOne);

        $this->bastSignature($terminOne, $terminOneApprover, 'bast-t1-token');
        $this->bastSignature($terminTwo, $terminTwoApprover, 'bast-t2-token');

        $this->actingAs($admin)
            ->post(route('admin.lhpp.approval.resend-all'))
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, '2 email berhasil dikirim'));

        Notification::assertSentTo($terminOneApprover, ApprovalRequestedNotification::class);
        Notification::assertSentTo($terminTwoApprover, ApprovalRequestedNotification::class);
    }

    public function test_admin_can_regenerate_all_expired_hpp_tokens_without_changing_valid_tokens(): void
    {
        Carbon::setTestNow('2026-10-21 15:30:00');
        Notification::fake();

        try {
            $admin = $this->admin();
            $expiredApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
            $validApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
            $diropsApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
            $draftApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);

            $expired = $this->hppSignature(
                $this->hpp($admin, 'REGENERATE-EXPIRED-HPP', Hpp::STATUS_IN_REVIEW),
                $expiredApprover,
                'expired-hpp-token',
                expiresAt: now()->subMinute(),
            );
            $valid = $this->hppSignature(
                $this->hpp($admin, 'REGENERATE-VALID-HPP', Hpp::STATUS_IN_REVIEW),
                $validApprover,
                'valid-hpp-token',
                expiresAt: now()->addDay(),
            );
            $dirops = $this->hppSignature(
                $this->hpp($admin, 'REGENERATE-DIROPS-HPP', Hpp::STATUS_IN_REVIEW),
                $diropsApprover,
                'expired-dirops-token',
                expiresAt: now()->subMinute(),
                roleKey: 'dirops',
            );
            $draft = $this->hppSignature(
                $this->hpp($admin, 'REGENERATE-DRAFT-HPP', Hpp::STATUS_DRAFT),
                $draftApprover,
                'expired-draft-token',
                expiresAt: now()->subMinute(),
            );

            $this->actingAs($admin)
                ->post(route('admin.hpp.approval-token.regenerate-expired-all'))
                ->assertRedirect()
                ->assertSessionHas('status', fn (string $message): bool => str_contains($message, '1 token berhasil diperbarui'));

            $this->assertNotSame('expired-hpp-token', $expired->fresh()->token);
            $this->assertTrue($expired->fresh()->token_expires_at->equalTo(now()->addDays(14)));
            $this->assertSame('valid-hpp-token', $valid->fresh()->token);
            $this->assertSame('expired-dirops-token', $dirops->fresh()->token);
            $this->assertSame('expired-draft-token', $draft->fresh()->token);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_can_regenerate_all_expired_bast_tokens_for_both_termins(): void
    {
        Carbon::setTestNow('2026-10-21 15:30:00');
        Notification::fake();

        try {
            $admin = $this->admin();
            $terminOneApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
            $terminTwoApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
            $validApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
            $order = $this->order($admin, 'REGENERATE-EXPIRED-BAST');
            $terminOne = $this->bast($admin, $order, 'termin_1');
            $terminTwo = $this->bast($admin, $order, 'termin_2', $terminOne);
            $validBast = $this->bast($admin, $this->order($admin, 'REGENERATE-VALID-BAST'), 'termin_1');

            $expiredTerminOne = $this->bastSignature($terminOne, $terminOneApprover, 'expired-bast-t1', now()->subMinute());
            $expiredTerminTwo = $this->bastSignature($terminTwo, $terminTwoApprover, 'expired-bast-t2', now()->subMinute());
            $valid = $this->bastSignature($validBast, $validApprover, 'valid-bast-token', now()->addDay());

            $this->actingAs($admin)
                ->post(route('admin.lhpp.approval-token.regenerate-expired-all'))
                ->assertRedirect()
                ->assertSessionHas('status', fn (string $message): bool => str_contains($message, '2 token berhasil diperbarui'));

            $this->assertNotSame('expired-bast-t1', $expiredTerminOne->fresh()->token);
            $this->assertNotSame('expired-bast-t2', $expiredTerminTwo->fresh()->token);
            $this->assertTrue($expiredTerminOne->fresh()->token_expires_at->equalTo(now()->addDays(14)));
            $this->assertTrue($expiredTerminTwo->fresh()->token_expires_at->equalTo(now()->addDays(14)));
            $this->assertSame('valid-bast-token', $valid->fresh()->token);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_pkm_can_resend_all_valid_active_bast_approvals(): void
    {
        Notification::fake();

        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
        $terminOneApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $terminTwoApprover = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $order = $this->order($pkm, 'PKM-ACTIVE-BAST');
        $terminOne = $this->bast($pkm, $order, 'termin_1');
        $terminTwo = $this->bast($pkm, $order, 'termin_2', $terminOne);

        $this->bastSignature($terminOne, $terminOneApprover, 'pkm-bast-t1-token');
        $this->bastSignature($terminTwo, $terminTwoApprover, 'pkm-bast-t2-token');

        $this->actingAs($pkm)
            ->post(route('pkm.lhpp.approval.resend-all'))
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, '2 email berhasil dikirim'));

        Notification::assertSentTo($terminOneApprover, ApprovalRequestedNotification::class);
        Notification::assertSentTo($terminTwoApprover, ApprovalRequestedNotification::class);
    }

    public function test_pkm_can_resend_all_valid_active_hpp_approvals(): void
    {
        Notification::fake();

        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
        $approver = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $hpp = $this->hpp($pkm, 'PKM-ACTIVE-HPP', Hpp::STATUS_IN_REVIEW);
        $this->hppSignature($hpp, $approver, 'pkm-active-hpp-token');

        $this->actingAs($pkm)
            ->post(route('pkm.hpp.approval.resend-all'))
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, '1 email berhasil dikirim'));

        Notification::assertSentTo($approver, ApprovalRequestedNotification::class);
    }

    public function test_pkm_hpp_bulk_resend_is_globally_limited_to_once_per_24_hours(): void
    {
        Carbon::setTestNow('2026-09-25 10:00:00');
        Notification::fake();

        try {
            $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
            $otherPkm = User::factory()->create(['role' => User::ROLE_PKM]);
            $approver = User::factory()->create(['role' => User::ROLE_APPROVER]);
            $hpp = $this->hpp($pkm, 'PKM-HPP-COOLDOWN', Hpp::STATUS_IN_REVIEW);
            $this->hppSignature($hpp, $approver, 'pkm-hpp-cooldown-token', expiresAt: now()->addDays(3));

            $this->actingAs($pkm)
                ->post(route('pkm.hpp.approval.resend-all'))
                ->assertRedirect()
                ->assertSessionHas('status');

            $this->actingAs($otherPkm)
                ->post(route('pkm.hpp.approval.resend-all'))
                ->assertRedirect()
                ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'sekali setiap 24 jam'));

            Notification::assertSentToTimes($approver, ApprovalRequestedNotification::class, 1);

            $this->actingAs($pkm)
                ->get(route('pkm.hpp.index', ['tab' => 'in_approval']))
                ->assertOk()
                ->assertSee('data-resend-available-at=', false)
                ->assertSee('data-resend-cooldown-label', false)
                ->assertSee('disabled', false);

            Carbon::setTestNow(now()->addDay());

            $this->actingAs($otherPkm)
                ->post(route('pkm.hpp.approval.resend-all'))
                ->assertRedirect()
                ->assertSessionHas('status');

            Notification::assertSentToTimes($approver, ApprovalRequestedNotification::class, 2);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_pkm_bast_bulk_resend_is_globally_limited_to_once_per_24_hours(): void
    {
        Carbon::setTestNow('2026-09-25 11:00:00');
        Notification::fake();

        try {
            $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
            $otherPkm = User::factory()->create(['role' => User::ROLE_PKM]);
            $approver = User::factory()->create(['role' => User::ROLE_APPROVER]);
            $order = $this->order($pkm, 'PKM-BAST-COOLDOWN');
            $bast = $this->bast($pkm, $order, 'termin_1');
            $this->bastSignature($bast, $approver, 'pkm-bast-cooldown-token', now()->addDays(3));

            $this->actingAs($pkm)
                ->post(route('pkm.lhpp.approval.resend-all'))
                ->assertRedirect()
                ->assertSessionHas('status');

            $this->actingAs($otherPkm)
                ->post(route('pkm.lhpp.approval.resend-all'))
                ->assertRedirect()
                ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'sekali setiap 24 jam'));

            Notification::assertSentToTimes($approver, ApprovalRequestedNotification::class, 1);

            $this->actingAs($pkm)
                ->get(route('pkm.lhpp.index', ['tab' => 'in_progress']))
                ->assertOk()
                ->assertSee('data-resend-available-at=', false)
                ->assertSee('data-resend-cooldown-label', false)
                ->assertSee('disabled', false);

            Carbon::setTestNow(now()->addDay());

            $this->actingAs($otherPkm)
                ->post(route('pkm.lhpp.approval.resend-all'))
                ->assertRedirect()
                ->assertSessionHas('status');

            Notification::assertSentToTimes($approver, ApprovalRequestedNotification::class, 2);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_bulk_resend_is_not_affected_by_pkm_cooldown(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $approver = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $hpp = $this->hpp($admin, 'ADMIN-NO-COOLDOWN', Hpp::STATUS_IN_REVIEW);
        $this->hppSignature($hpp, $approver, 'admin-no-cooldown-token');

        $this->actingAs($admin)->post(route('admin.hpp.approval.resend-all'))->assertRedirect();
        $this->actingAs($admin)->post(route('admin.hpp.approval.resend-all'))->assertRedirect();

        Notification::assertSentToTimes($approver, ApprovalRequestedNotification::class, 2);
    }

    public function test_non_admin_cannot_use_bulk_resend_endpoints(): void
    {
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);

        $this->actingAs($pkm)
            ->post(route('admin.hpp.approval.resend-all'))
            ->assertForbidden();

        $this->actingAs($pkm)
            ->post(route('admin.lhpp.approval.resend-all'))
            ->assertForbidden();

        $this->actingAs($pkm)
            ->post(route('admin.hpp.approval-token.regenerate-expired-all'))
            ->assertForbidden();

        $this->actingAs($pkm)
            ->post(route('admin.lhpp.approval-token.regenerate-expired-all'))
            ->assertForbidden();
    }

    public function test_non_pkm_user_cannot_use_pkm_bulk_resend_endpoints(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);

        $this->actingAs($user)
            ->post(route('pkm.lhpp.approval.resend-all'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('pkm.hpp.approval.resend-all'))
            ->assertForbidden();
    }

    public function test_bulk_resend_dispatches_queued_jobs_and_releases_pkm_cooldown_when_no_reminders_queued(): void
    {
        Queue::fake();

        $admin = $this->admin();
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
        $approver = User::factory()->create(['role' => User::ROLE_APPROVER]);

        $hpp = $this->hpp($admin, 'QUEUED-HPP', Hpp::STATUS_IN_REVIEW);
        $hppSignature = $this->hppSignature($hpp, $approver, 'queued-hpp-token');

        $order = $this->order($admin, 'QUEUED-BAST');
        $bast = $this->bast($admin, $order, 'termin_1');
        $bastSignature = $this->bastSignature($bast, $approver, 'queued-bast-token');

        $this->actingAs($admin)
            ->post(route('admin.hpp.approval.resend-all'))
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.lhpp.approval.resend-all'))
            ->assertRedirect();

        Queue::assertPushed(
            SendBulkApprovalReminderJob::class,
            fn (SendBulkApprovalReminderJob $job): bool => $job->documentType === SendBulkApprovalReminderJob::TYPE_HPP
                && $job->signatureId === $hppSignature->id
        );
        Queue::assertPushed(
            SendBulkApprovalReminderJob::class,
            fn (SendBulkApprovalReminderJob $job): bool => $job->documentType === SendBulkApprovalReminderJob::TYPE_BAST
                && $job->signatureId === $bastSignature->id
        );

        $hppSignature->update(['status' => HppSignature::STATUS_SIGNED]);

        $this->actingAs($pkm)
            ->post(route('pkm.hpp.approval.resend-all'))
            ->assertRedirect();

        $this->assertNull(
            app(PkmBulkResendCooldownService::class)->availableAt(PkmBulkResendCooldownService::DOCUMENT_HPP)
        );
    }

    public function test_send_bulk_approval_reminder_job_skips_stale_dirops_or_expired_signatures(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $approver = User::factory()->create(['role' => User::ROLE_APPROVER]);

        $hpp = $this->hpp($admin, 'STALE-HPP', Hpp::STATUS_IN_REVIEW);
        $signedHppSignature = $this->hppSignature($hpp, $approver, 'signed-hpp-token');
        $signedHppSignature->update(['status' => HppSignature::STATUS_SIGNED]);

        $expiredHppSignature = $this->hppSignature($hpp, $approver, 'expired-job-hpp-token', expiresAt: now()->subMinute());
        $diropsHppSignature = $this->hppSignature($hpp, $approver, 'dirops-job-hpp-token', roleKey: 'dirops');

        $order = $this->order($admin, 'STALE-BAST');
        $bast = $this->bast($admin, $order, 'termin_1');
        $expiredBastSignature = $this->bastSignature($bast, $approver, 'expired-job-bast-token', now()->subMinute());

        $approvedBast = $this->bast($admin, $this->order($admin, 'APPROVED-BAST'), 'termin_1');
        $approvedBast->update(['approval_status' => LhppBast::APPROVAL_APPROVED]);
        $approvedBastSignature = $this->bastSignature($approvedBast, $approver, 'approved-job-bast-token');

        $notificationService = app(ApprovalNotificationService::class);

        $job = new SendBulkApprovalReminderJob(SendBulkApprovalReminderJob::TYPE_HPP, $signedHppSignature->id);
        $this->assertSame(3, $job->tries);
        $this->assertSame([30, 120, 300], $job->backoff);
        $this->assertSame(60, $job->timeout);
        $job->handle($notificationService);

        (new SendBulkApprovalReminderJob(SendBulkApprovalReminderJob::TYPE_HPP, $expiredHppSignature->id))
            ->handle($notificationService);
        (new SendBulkApprovalReminderJob(SendBulkApprovalReminderJob::TYPE_HPP, $diropsHppSignature->id))
            ->handle($notificationService);
        (new SendBulkApprovalReminderJob(SendBulkApprovalReminderJob::TYPE_BAST, $expiredBastSignature->id))
            ->handle($notificationService);
        (new SendBulkApprovalReminderJob(SendBulkApprovalReminderJob::TYPE_BAST, $approvedBastSignature->id))
            ->handle($notificationService);

        Notification::assertNothingSent();
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);
    }

    private function order(User $creator, string $suffix): Order
    {
        return Order::query()->create([
            'nomor_order' => 'ORDER-'.$suffix,
            'notifikasi' => 'NOTIF-'.$suffix,
            'nama_pekerjaan' => 'Pekerjaan '.$suffix,
            'unit_kerja' => 'Unit Test',
            'seksi' => 'Seksi Test',
            'deskripsi' => 'Deskripsi Test',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => now()->toDateString(),
            'target_selesai' => now()->addWeek()->toDateString(),
            'created_by' => $creator->id,
        ]);
    }

    private function hpp(User $creator, string $suffix, string $status): Hpp
    {
        $order = $this->order($creator, $suffix);

        return Hpp::query()->create([
            'order_id' => $order->id,
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => 'Dalam',
            'nilai_hpp_bucket' => 'under',
            'item_groups' => [],
            'approval_flow' => [],
            'total_keseluruhan' => 1000000,
            'status' => $status,
            'created_by' => $creator->id,
        ]);
    }

    private function hppSignature(
        Hpp $hpp,
        User $signer,
        string $token,
        ?\DateTimeInterface $expiresAt = null,
        string $roleKey = 'manager_peminta',
    ): HppSignature {
        return $hpp->signatures()->create([
            'step_order' => 1,
            'role_key' => $roleKey,
            'role_label' => $roleKey === 'dirops' ? 'DIROPS' : 'Manager Peminta',
            'signer_user_id' => $signer->id,
            'signer_name_snapshot' => $signer->name,
            'signer_position_snapshot' => 'Approver',
            'status' => HppSignature::STATUS_PENDING,
            'token_hash' => hash('sha256', $token),
            'token' => $token,
            'token_expires_at' => $expiresAt ?: now()->addDay(),
        ]);
    }

    private function bast(User $creator, Order $order, string $terminType, ?LhppBast $parent = null): LhppBast
    {
        return LhppBast::query()->create([
            'order_id' => $order->id,
            'termin_type' => $terminType,
            'parent_lhpp_bast_id' => $parent?->id,
            'nomor_order' => $order->nomor_order,
            'notifikasi' => $order->notifikasi,
            'deskripsi_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'tanggal_bast' => now()->toDateString(),
            'total_aktual_biaya' => 1000000,
            'termin_1_nilai' => 950000,
            'termin_2_nilai' => 50000,
            'approval_threshold' => 'under_250',
            'approval_flow' => [],
            'approval_status' => LhppBast::APPROVAL_IN_REVIEW,
            'quality_control_status' => 'approved',
            'created_by' => $creator->id,
            'updated_by' => $creator->id,
        ]);
    }

    private function bastSignature(
        LhppBast $bast,
        User $signer,
        string $token,
        ?\DateTimeInterface $expiresAt = null,
    ): LhppBastSignature {
        return $bast->signatures()->create([
            'step_order' => 1,
            'role_key' => 'manager_pkm',
            'role_label' => 'Manager PKM',
            'signer_user_id' => $signer->id,
            'signer_name_snapshot' => $signer->name,
            'signer_position_snapshot' => 'Manager PKM',
            'status' => LhppBastSignature::STATUS_PENDING,
            'token_hash' => hash('sha256', $token),
            'token' => $token,
            'token_expires_at' => $expiresAt ?: now()->addDay(),
        ]);
    }
}
