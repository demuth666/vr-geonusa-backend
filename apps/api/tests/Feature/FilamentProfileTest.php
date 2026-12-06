<?php

namespace Tests\Feature;

use App\Domain\Identity\Enums\UserRole;
use App\Filament\Pages\Auth\EditProfile;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FilamentProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_guest_is_redirected_and_student_is_forbidden_from_profile_page(): void
    {
        $this->get('/admin/profile')->assertRedirect('/admin/login');

        $student = $this->createUser(UserRole::Student);

        $this->actingAs($student)
            ->get('/admin/profile')
            ->assertForbidden();
    }

    #[DataProvider('internalRoles')]
    public function test_internal_roles_can_access_profile_page(UserRole $role): void
    {
        $user = $this->createUser($role);

        $this->actingAs($user)
            ->get('/admin/profile')
            ->assertOk()
            ->assertSeeLivewire(EditProfile::class);
    }

    public function test_admin_can_change_password_with_valid_current_password(): void
    {
        $admin = $this->createUser(UserRole::SuperAdmin);

        $this->actingAs($admin);

        Livewire::test(EditProfile::class)
            ->assertFormFieldExists('email')
            ->assertFormFieldExists('password')
            ->assertFormFieldExists('passwordConfirmation')
            ->assertFormFieldExists('currentPassword')
            ->assertFormFieldDoesNotExist('name')
            ->fillForm([
                'email' => $admin->email,
                'password' => 'new-secure-password-123',
                'passwordConfirmation' => 'new-secure-password-123',
                'currentPassword' => 'password',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $admin->refresh();

        $this->assertTrue(Hash::check('new-secure-password-123', $admin->password));
        $this->assertFalse(Hash::check('password', $admin->password));
        $this->assertSame(UserRole::SuperAdmin, $admin->role);
    }

    public function test_changing_password_requires_valid_current_password_and_matching_confirmation(): void
    {
        $admin = $this->createUser(UserRole::SuperAdmin);

        $this->actingAs($admin);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'email' => $admin->email,
                'password' => 'new-secure-password-123',
                'passwordConfirmation' => 'different-password-123',
                'currentPassword' => 'wrong-current-password',
            ])
            ->call('save')
            ->assertHasFormErrors([
                'password' => 'same',
                'currentPassword' => 'current_password',
            ]);

        $this->assertTrue(Hash::check('password', $admin->fresh()->password));
    }

    public function test_admin_can_update_email_with_valid_current_password(): void
    {
        $admin = $this->createUser(UserRole::SuperAdmin);

        $this->actingAs($admin);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'email' => 'updated-admin@example.test',
                'currentPassword' => 'password',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('updated-admin@example.test', $admin->fresh()->email);
        $this->assertTrue(Hash::check('password', $admin->fresh()->password));
    }

    /** @return array<string, array{UserRole}> */
    public static function internalRoles(): array
    {
        return [
            'super admin' => [UserRole::SuperAdmin],
            'researcher' => [UserRole::Researcher],
            'teacher' => [UserRole::Teacher],
        ];
    }
}
