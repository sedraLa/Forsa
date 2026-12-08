<?php

namespace Tests\Feature;

use App\Enums\CompanyMembershipRole;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_user_can_create_a_company_and_becomes_owner(): void
    {
        $user = User::factory()->create(['role' => UserRole::Company]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'city' => 'Riyadh',
        ])
            ->assertStatus(201)
            ->assertJsonPath('company.name', 'Acme Corp');

        $this->assertDatabaseHas('company_user', [
            'user_id'         => $user->id,
            'membership_role' => CompanyMembershipRole::Owner->value,
        ]);
    }

    public function test_company_user_can_list_their_own_companies(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $other   = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Mine', 'city' => 'Jeddah']);
        $foreign = Company::create(['name' => 'Theirs', 'city' => 'Dammam']);

        $company->users()->attach($user->id, ['membership_role' => CompanyMembershipRole::Owner->value]);
        $foreign->users()->attach($other->id, ['membership_role' => CompanyMembershipRole::Owner->value]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/companies')
            ->assertStatus(200)
            ->assertJsonCount(1, 'companies');

        $this->assertEquals('Mine', $response->json('companies.0.name'));
    }

    public function test_company_owner_can_update_their_company(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Old Name', 'city' => 'Riyadh']);
        $company->users()->attach($user->id, ['membership_role' => CompanyMembershipRole::Owner->value]);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/companies/{$company->id}", [
            'name' => 'New Name',
            'city' => 'Jeddah',
        ])
            ->assertStatus(200)
            ->assertJsonPath('company.name', 'New Name');
    }

    public function test_company_user_cannot_access_another_companys_profile(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $other   = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Other Co', 'city' => 'Mecca']);
        $company->users()->attach($other->id, ['membership_role' => CompanyMembershipRole::Owner->value]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/companies/{$company->id}")
            ->assertStatus(403);
    }

    public function test_candidate_cannot_access_company_endpoints(): void
    {
        $user = User::factory()->create(['role' => UserRole::Candidate]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/companies', ['name' => 'X', 'city' => 'Y'])
            ->assertStatus(403);
    }

    public function test_company_user_cannot_set_verification_fields(): void
    {
        $user    = User::factory()->create(['role' => UserRole::Company]);
        $company = Company::create(['name' => 'Corp', 'city' => 'Riyadh']);
        $company->users()->attach($user->id, ['membership_role' => CompanyMembershipRole::Owner->value]);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/companies/{$company->id}", [
            'name'                => 'Corp',
            'city'                => 'Riyadh',
            'verification_status' => 'verified',
            'verified_at'         => now()->toDateTimeString(),
            'verified_by'         => $user->id,
        ])->assertStatus(200);

        $this->assertDatabaseHas('companies', [
            'id'                  => $company->id,
            'verification_status' => 'pending',
        ]);
    }
}
