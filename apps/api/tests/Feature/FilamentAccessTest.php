<?php

namespace Tests\Feature;

use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Models\User;
use App\Filament\Resources\HeritageSites\HeritageSiteResource;
use App\Filament\Resources\LearningExperienceRevisions\LearningExperienceRevisionResource;
use App\Filament\Resources\PanoramaNodes\PanoramaNodeResource;
use App\Filament\Resources\Questions\QuestionResource;
use App\Filament\Resources\Quizzes\QuizResource;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FilamentAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_filament_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_students_cannot_access_filament(): void
    {
        $student = User::create([
            'email' => 'student-panel@example.test',
            'password' => 'password',
        ]);

        $this->actingAs($student)
            ->get('/admin')
            ->assertForbidden();
    }

    #[DataProvider('internalRoles')]
    public function test_internal_roles_can_access_filament(UserRole $role): void
    {
        $user = User::create([
            'email' => "{$role->value}@example.test",
            'password' => 'password',
            'role' => $role,
        ]);

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk();
    }

    #[DataProvider('internalRoles')]
    public function test_rarely_used_resources_are_hidden_from_sidebar_navigation_but_remain_accessible(UserRole $role): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $user = User::create([
            'email' => "nav-{$role->value}@example.test",
            'password' => 'password',
            'role' => $role,
        ]);

        $hiddenResources = [
            HeritageSiteResource::class,
            LearningExperienceRevisionResource::class,
            QuizResource::class,
            QuestionResource::class,
        ];

        $response = $this->actingAs($user)
            ->get('/admin')
            ->assertOk();

        $this->assertTrue(PanoramaNodeResource::shouldRegisterNavigation());
        $response->assertSee(PanoramaNodeResource::getUrl('index'), escape: false);

        foreach ($hiddenResources as $resource) {
            $url = $resource::getUrl('index');

            $this->assertFalse($resource::shouldRegisterNavigation());
            $response->assertDontSee($url, escape: false);
            $this->get($url)->assertOk();
        }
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
