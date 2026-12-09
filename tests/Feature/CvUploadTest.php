<?php

namespace Tests\Feature;

use App\Contracts\FileScannerInterface;
use App\Enums\CompanyMembershipRole;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\Attachment;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class CvUploadTest extends TestCase
{
    use RefreshDatabase;

    private const PDF_CONTENT = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] >>\nendobj\ntrailer\n<< /Size 4 /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function mockScanner(bool $clean): void
    {
        $this->instance(FileScannerInterface::class, Mockery::mock(FileScannerInterface::class)
            ->shouldReceive('scan')
            ->andReturn($clean)
            ->getMock());
    }

    private function candidate(): array
    {
        $user    = User::factory()->create(['role' => UserRole::Candidate]);
        $profile = CandidateProfile::create(['user_id' => $user->id]);
        return [$user, $profile];
    }

    private function companyWithJob(): array
    {
        $owner   = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Acme', 'city' => 'Riyadh']);
        $company->users()->attach($owner->id, ['membership_role' => CompanyMembershipRole::Owner->value]);

        $job = new JobListing([
            'title'           => 'Dev',
            'description'     => 'Code.',
            'city'            => 'Riyadh',
            'employment_type' => EmploymentType::FullTime,
        ]);
        $job->company_id   = $company->id;
        $job->created_by   = $owner->id;
        $job->status       = JobStatus::Published;
        $job->published_at  = now();
        $job->save();

        return [$owner, $company, $job];
    }

    private function applyToJob(CandidateProfile $profile, JobListing $job): Application
    {
        $app = new Application();
        $app->job_listing_id       = $job->id;
        $app->candidate_profile_id = $profile->id;
        $app->status               = \App\Enums\ApplicationStatus::Submitted;
        $app->save();
        return $app;
    }

    public function test_candidate_can_upload_a_valid_pdf(): void
    {
        $this->mockScanner(true);

        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('cv.pdf', self::PDF_CONTENT);

        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])
            ->assertStatus(201)
            ->assertJsonStructure(['message', 'attachment' => ['id', 'type', 'original_name', 'mime_type', 'size']]);

        $this->assertDatabaseCount('attachments', 1);
        $this->assertDatabaseHas('attachments', [
            'type'          => 'cv',
            'original_name' => 'cv.pdf',
            'mime_type'     => 'application/pdf',
        ]);

        $record = Attachment::first();
        $this->assertTrue(Storage::disk('local')->exists($record->path));
        $this->assertStringStartsWith('cvs/', $record->path);
    }

    public function test_upload_rejects_non_pdf_files(): void
    {
        $this->mockScanner(true);

        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->create('cv.docx', 100);

        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cv']);

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_upload_rejects_pdf_extension_with_invalid_content(): void
    {
        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('cv.pdf', 'this is plain text, not a pdf');

        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])
            ->assertStatus(422);

        $this->assertDatabaseCount('attachments', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles('cvs'));
    }

    public function test_upload_rejects_files_larger_than_5mb(): void
    {
        $this->mockScanner(true);

        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $content = self::PDF_CONTENT . str_repeat('A', 6 * 1024 * 1024);
        $file    = UploadedFile::fake()->createWithContent('cv.pdf', $content);

        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])
            ->assertStatus(422);

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_scanner_rejection_prevents_storage(): void
    {
        $this->mockScanner(false);

        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('cv.pdf', self::PDF_CONTENT);

        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])
            ->assertStatus(422);

        $this->assertDatabaseCount('attachments', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles('cvs'));
    }

    public function test_real_scanner_rejects_fake_pdf_content(): void
    {
        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $content = "MZ\x90\x00\x03" . str_repeat("\x00", 100) . str_repeat('A', 10);
        $file    = UploadedFile::fake()->createWithContent('cv.pdf', $content);

        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])
            ->assertStatus(422);

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_candidate_can_replace_cv_without_orphaned_files(): void
    {
        $this->mockScanner(true);

        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $first = UploadedFile::fake()->createWithContent('old-cv.pdf', self::PDF_CONTENT);
        $this->postJson('/api/v1/candidate/cv', ['cv' => $first])->assertStatus(201);

        $oldRecord = Attachment::first();
        $oldPath   = $oldRecord->path;

        $second = UploadedFile::fake()->createWithContent('new-cv.pdf', self::PDF_CONTENT);
        $this->postJson('/api/v1/candidate/cv', ['cv' => $second])
            ->assertStatus(201)
            ->assertJsonPath('attachment.original_name', 'new-cv.pdf');

        $this->assertDatabaseCount('attachments', 1);
        $this->assertFalse(Storage::disk('local')->exists($oldPath));

        $newRecord = Attachment::first();
        $this->assertNotEquals($oldPath, $newRecord->path);
        $this->assertTrue(Storage::disk('local')->exists($newRecord->path));
    }

    public function test_candidate_can_download_their_own_cv(): void
    {
        $this->mockScanner(true);

        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('cv.pdf', self::PDF_CONTENT);
        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])->assertStatus(201);

        $this->getJson('/api/v1/candidate/cv')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_candidate_cannot_download_another_candidates_cv(): void
    {
        $this->mockScanner(true);

        [$user1, $profile1] = $this->candidate();
        [$user2, $profile2] = $this->candidate();

        Sanctum::actingAs($user1);
        $file = UploadedFile::fake()->createWithContent('cv.pdf', self::PDF_CONTENT);
        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])->assertStatus(201);

        Sanctum::actingAs($user2);

        $this->getJson("/api/v1/candidate/cv?profile_id={$profile1->id}")
            ->assertStatus(403);
    }

    public function test_company_member_can_download_cv_of_candidate_who_applied(): void
    {
        $this->mockScanner(true);

        [$owner, $company, $job] = $this->companyWithJob();
        [$candidate, $profile]  = $this->candidate();

        $this->applyToJob($profile, $job);

        Sanctum::actingAs($candidate);
        $file = UploadedFile::fake()->createWithContent('cv.pdf', self::PDF_CONTENT);
        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])->assertStatus(201);

        Sanctum::actingAs($owner);

        $this->getJson("/api/v1/candidate/cv?profile_id={$profile->id}")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_company_member_cannot_download_cv_without_application(): void
    {
        $this->mockScanner(true);

        [$owner, $company, $job] = $this->companyWithJob();
        [$candidate, $profile]   = $this->candidate();

        Sanctum::actingAs($candidate);
        $file = UploadedFile::fake()->createWithContent('cv.pdf', self::PDF_CONTENT);
        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])->assertStatus(201);

        Sanctum::actingAs($owner);

        $this->getJson("/api/v1/candidate/cv?profile_id={$profile->id}")
            ->assertStatus(403);
    }

    public function test_company_member_cannot_download_cv_of_unrelated_candidate(): void
    {
        $this->mockScanner(true);

        [$owner, $company, $job] = $this->companyWithJob();

        [$someCandidate, $appliedProfile] = $this->candidate();
        [$otherCandidate, $otherProfile]  = $this->candidate();

        $this->applyToJob($appliedProfile, $job);

        Sanctum::actingAs($otherCandidate);
        $file = UploadedFile::fake()->createWithContent('cv.pdf', self::PDF_CONTENT);
        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])->assertStatus(201);

        Sanctum::actingAs($owner);

        $this->getJson("/api/v1/candidate/cv?profile_id={$otherProfile->id}")
            ->assertStatus(403);
    }

    public function test_admin_can_download_any_cv(): void
    {
        $this->mockScanner(true);

        [$candidate, $profile] = $this->candidate();

        Sanctum::actingAs($candidate);
        $file = UploadedFile::fake()->createWithContent('cv.pdf', self::PDF_CONTENT);
        $this->postJson('/api/v1/candidate/cv', ['cv' => $file])->assertStatus(201);

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Sanctum::actingAs($admin);

        $this->getJson("/api/v1/candidate/cv?profile_id={$profile->id}")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_unauthenticated_users_receive_401(): void
    {
        $this->getJson('/api/v1/candidate/cv')
            ->assertStatus(401);

        $this->postJson('/api/v1/candidate/cv')
            ->assertStatus(401);
    }

    public function test_download_returns_404_when_no_cv_exists(): void
    {
        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/candidate/cv')
            ->assertStatus(404);
    }

    public function test_responses_do_not_expose_private_paths(): void
    {
        $this->mockScanner(true);

        [$user] = $this->candidate();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('cv.pdf', self::PDF_CONTENT);
        $response = $this->postJson('/api/v1/candidate/cv', ['cv' => $file]);
        $response->assertStatus(201);

        $json = $response->json('attachment');
        $this->assertArrayNotHasKey('path', $json);
        $this->assertArrayNotHasKey('disk', $json);

        $this->assertFalse(str_contains($response->getContent(), 'storage' . DIRECTORY_SEPARATOR . 'app'));
    }
}
