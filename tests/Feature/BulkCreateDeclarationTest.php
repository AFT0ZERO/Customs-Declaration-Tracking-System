<?php

namespace Tests\Feature;

use App\Models\CustomDeclaration;
use App\Models\DeclarationHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkCreateDeclarationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'declaration_numbers' => "1001\n1002, 1003 1003",
            'declaration_type'    => '220',
            'year'                => 2025,
            'status'              => 'عمان',
            'description'         => 'ملاحظة مشتركة',
        ], $overrides);
    }

    public function test_guest_cannot_bulk_create(): void
    {
        $this->post('/declaration/store-bulk', $this->payload())->assertRedirect('/');
        $this->assertDatabaseCount('custom_declarations', 0);
    }

    public function test_creates_all_numbers_with_shared_fields_and_history(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/declaration/store-bulk', $this->payload())
            ->assertRedirect()
            ->assertSessionHas('success');

        // 1003 was entered twice but is created once
        $this->assertSame(3, CustomDeclaration::count());
        foreach (['1001', '1002', '1003'] as $n) {
            $this->assertDatabaseHas('custom_declarations', [
                'declaration_number' => $n,
                'declaration_type'   => '220',
                'year'               => 2025,
                'status'             => 'عمان',
            ]);
        }
        $this->assertSame(3, DeclarationHistory::where('description', 'ملاحظة مشتركة')
            ->where('user_id', $user->id)->count());
    }

    public function test_existing_numbers_are_skipped_including_archived(): void
    {
        $user = User::factory()->create();
        CustomDeclaration::create(['declaration_number' => '1001', 'declaration_type' => '220', 'year' => 2025, 'status' => 'عمان']);
        $archived = CustomDeclaration::create(['declaration_number' => '1002', 'declaration_type' => '220', 'year' => 2025, 'status' => 'العقبة الارشيف']);
        $archived->delete();

        $this->actingAs($user)->post('/declaration/store-bulk', $this->payload())
            ->assertSessionHas('bulk_skipped', ['1001', '1002']);

        $this->assertSame(3, CustomDeclaration::withTrashed()->count());
        $this->assertDatabaseHas('custom_declarations', ['declaration_number' => '1003']);
    }

    public function test_same_number_in_other_center_is_not_skipped(): void
    {
        $user = User::factory()->create();
        CustomDeclaration::create(['declaration_number' => '1001', 'declaration_type' => '224', 'year' => 2025, 'status' => 'عمان']);

        $this->actingAs($user)->post('/declaration/store-bulk', $this->payload(['declaration_numbers' => '1001']))
            ->assertSessionMissing('bulk_skipped');

        $this->assertSame(2, CustomDeclaration::count());
    }

    public function test_archive_status_soft_deletes_created_records(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/declaration/store-bulk', $this->payload(['status' => 'العقبة الارشيف']));

        $this->assertSame(0, CustomDeclaration::count());
        $this->assertSame(3, CustomDeclaration::onlyTrashed()->count());
    }

    public function test_long_numbers_are_normalised_like_single_create(): void
    {
        $user = User::factory()->create();
        $long = '12345678901234567' . '0102030'; // first 17 chars dropped, zeros removed

        $this->actingAs($user)->post('/declaration/store-bulk', $this->payload(['declaration_numbers' => $long]));

        $this->assertDatabaseHas('custom_declarations', ['declaration_number' => '123']);
    }

    public function test_validation_rejects_empty_numbers(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/declaration/store-bulk', $this->payload(['declaration_numbers' => " , \n "]))
            ->assertSessionHasErrors('declaration_numbers');

        $this->assertDatabaseCount('custom_declarations', 0);
    }

    public function test_validation_rejects_too_many_numbers(): void
    {
        $user = User::factory()->create();
        $numbers = implode("\n", range(1, 501));

        $this->actingAs($user)->post('/declaration/store-bulk', $this->payload(['declaration_numbers' => $numbers]))
            ->assertSessionHasErrors('declaration_numbers');

        $this->assertDatabaseCount('custom_declarations', 0);
    }
}
