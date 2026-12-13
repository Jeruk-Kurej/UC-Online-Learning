<?php

use App\Models\Business;
use App\Models\User;

test('admin can view user edit screen', function () {
    $admin = User::factory()->admin()->create();
    $targetUser = User::factory()->create([
        'role' => 'user',
        'name' => 'Naqiya Salsabila Yasmien',
        'slug' => 'naqiya-salsabila-yasmien',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('users.edit', $targetUser));

    $response->assertStatus(200);
});

test('admin can update user successfully without 500 server error', function () {
    $admin = User::factory()->admin()->create();
    $targetUser = User::factory()->create([
        'role' => 'user',
        'name' => 'Naqiya Salsabila Yasmien',
        'slug' => 'naqiya-salsabila-yasmien',
    ]);

    $updateData = [
        'name' => 'Naqiya Salsabila Yasmien Updated',
        'email' => $targetUser->email,
        'role' => 'user',
        'student_status' => 'active',
        'prefix_title' => 'S.Tr.Kom',
        'suffix_title' => 'M.Kom',
        'personal_email' => 'naqiya@example.com',
        'phone_number' => '081234567890',
        'mobile_number' => '081234567890',
        'whatsapp' => '081234567890',
        'linkedin' => 'https://linkedin.com/in/naqiya',
        'nis' => '12345678',
        'year_of_enrollment' => '2023',
        'graduate_year' => '2027',
        'major' => 'Corporate Entrepreneurship',
        'current_status' => 'Entrepreneur',
        'testimony' => 'Great program!',
        'activities_caption' => 'Updated activities caption',
        'is_visible' => '1',
    ];

    $response = $this->actingAs($admin)
        ->put(route('users.update', $targetUser), $updateData);

    $response->assertStatus(302);
    $response->assertRedirect(route('users.show', $targetUser));

    $this->assertDatabaseHas('users', [
        'id' => $targetUser->id,
        'name' => 'Naqiya Salsabila Yasmien Updated',
        'activities_caption' => 'Updated activities caption',
    ]);
});

test('admin forms load only the columns their dropdowns show, in the same order', function () {
    $admin = User::factory()->admin()->create();
    $zed = User::factory()->create(['name' => 'Zed Owner']);
    $amy = User::factory()->create(['name' => 'Amy Owner']);
    $business = Business::factory()->for($zed)->create(['name' => 'Kopi Zed']);

    $userForm = $this->actingAs($admin)->get(route('users.create'))->assertOk();
    $owned = $userForm->viewData('availableBusinesses')->first();

    expect(array_keys($owned->getAttributes()))->toBe(['id', 'name', 'user_id'])
        ->and(array_keys($owned->user->getAttributes()))->toBe(['id', 'name']);
    $userForm->assertSee('Kopi Zed (current owner: Zed Owner)', false);

    $owners = $this->actingAs($admin)->get(route('businesses.create'))->assertOk()->viewData('users');

    expect($owners->pluck('name')->all())->toBe(['Amy Owner', 'Zed Owner'])
        ->and(array_keys($owners->first()->getAttributes()))->toBe(['id', 'name', 'email'])
        ->and($owners->first()->is($amy))->toBeTrue();
});
