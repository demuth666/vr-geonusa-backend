<?php

namespace Tests\Feature;

use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Models\StudentProfile;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\Classroom;
use App\Domain\School\Models\School;
use App\Filament\Resources\Students\Pages\ManageStudents;
use App\Filament\Resources\Students\StudentResource;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('local');
    }

    public function test_super_admin_can_download_import_template_csv(): void
    {
        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        Livewire::test(ManageStudents::class)
            ->callAction('downloadTemplate')
            ->assertFileDownloaded('template-import-siswa.csv');
    }

    public function test_super_admin_can_import_students_from_semicolon_csv_and_download_recap(): void
    {
        $school = School::create(['name' => 'SMP Negeri 1 Borobudur']);
        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $csvContent = "\xEF\xBB\xBF"."Kelas SMP;Nama Siswa\nVII A;Ahmad Fauzi\nVII A;Siti Aminah\nVIII B;Ahmad Fauzi\n";
        $file = UploadedFile::fake()->createWithContent('data-siswa.csv', $csvContent);

        $component = $this->callFilamentAction(
            Livewire::test(ManageStudents::class),
            'import',
            [
                'school_id' => $school->id,
                'default_password' => 'siswabaru123',
                'file' => $file,
            ],
        );

        $component
            ->assertHasNoActionErrors()
            ->assertNotified('Import siswa selesai')
            ->assertFileDownloaded();

        $this->assertDatabaseCount('student_profiles', 3);
        $this->assertDatabaseCount('research_participants', 3);

        $classViiA = Classroom::query()
            ->where('school_id', $school->id)
            ->where('name', 'VII A')
            ->sole();
        $classViiiB = Classroom::query()
            ->where('school_id', $school->id)
            ->where('name', 'VIII B')
            ->sole();

        $this->assertSame(2, $classViiA->studentProfiles()->count());
        $this->assertSame(1, $classViiiB->studentProfiles()->count());

        $ahmadEmails = StudentProfile::query()
            ->where('school_id', $school->id)
            ->where('name', 'Ahmad Fauzi')
            ->with('user')
            ->get()
            ->pluck('user.email')
            ->all();

        $this->assertCount(2, $ahmadEmails);
        $this->assertCount(2, array_unique($ahmadEmails));
        $this->assertContains('ahmad.fauzi@siswa.geonusa.id', $ahmadEmails);
        $this->assertContains('ahmad.fauzi.2@siswa.geonusa.id', $ahmadEmails);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ahmad.fauzi@siswa.geonusa.id',
            'password' => 'siswabaru123',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.student_profile.name', 'Ahmad Fauzi')
            ->assertJsonPath('data.user.student_profile.school.name', 'SMP Negeri 1 Borobudur')
            ->assertJsonPath('data.user.student_profile.classrooms.0.name', 'VII A');
    }

    public function test_super_admin_can_import_students_from_xlsx_and_reimport_skips_existing_members(): void
    {
        $school = School::create(['name' => 'SMP Negeri 2 Mungkid']);
        $existingClassroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'IX C',
        ]);
        $existingUser = User::create([
            'email' => 'dewi.lestari@siswa.geonusa.id',
            'password' => 'old-password-123',
        ]);
        $existingProfile = StudentProfile::create([
            'user_id' => $existingUser->id,
            'school_id' => $school->id,
            'name' => 'Dewi Lestari',
            'student_number' => 'IXC-001',
        ]);
        $existingClassroom->studentProfiles()->attach($existingProfile->id);

        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $xlsxPath = $this->createXlsxFile([
            ['kelas', 'nama'],
            ['ix c', 'Dewi Lestari'],
            ['IX C', 'Rizky Pratama'],
        ]);

        try {
            $file = UploadedFile::fake()->createWithContent(
                'siswa-smp.xlsx',
                (string) file_get_contents($xlsxPath),
            );

            $component = $this->callFilamentAction(
                Livewire::test(ManageStudents::class),
                'import',
                [
                    'school_id' => $school->id,
                    'default_password' => 'sandibaru2026',
                    'file' => $file,
                ],
            );

            $component
                ->assertHasNoActionErrors()
                ->assertNotified('Import siswa selesai')
                ->assertFileDownloaded();
        } finally {
            if (is_file($xlsxPath)) {
                @unlink($xlsxPath);
            }
        }

        $this->assertSame(2, StudentProfile::query()->where('school_id', $school->id)->count());
        $this->assertSame(1, Classroom::query()->where('school_id', $school->id)->count());

        $rizkyProfile = StudentProfile::query()
            ->where('school_id', $school->id)
            ->where('name', 'Rizky Pratama')
            ->sole();
        $this->assertSame('IXC-002', $rizkyProfile->student_number);

        $this->postJson('/api/v1/auth/login', [
            'email' => $existingUser->email,
            'password' => 'old-password-123',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => $rizkyProfile->user->email,
            'password' => 'sandibaru2026',
        ])->assertOk();
    }

    public function test_import_rejects_missing_required_headers_without_partial_writes(): void
    {
        $school = School::create(['name' => 'SMP GeoNusa']);
        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $file = UploadedFile::fake()->createWithContent('salah-header.csv', "tingkat,murid\n7A,Budi\n");

        $component = $this->callFilamentAction(
            Livewire::test(ManageStudents::class),
            'import',
            [
                'school_id' => $school->id,
                'default_password' => 'siswabaru123',
                'file' => $file,
            ],
        );

        $component->assertNotified('Import siswa gagal');
        $this->assertDatabaseCount('student_profiles', 0);
        $this->assertDatabaseCount('classrooms', 0);
    }

    #[DataProvider('nonSuperAdminRoles')]
    public function test_non_super_admin_cannot_access_or_import_students(UserRole $role): void
    {
        $this->actingAs($this->createUser($role))
            ->get(StudentResource::getUrl('index'))
            ->assertForbidden();
    }

    /**
     * @return array<string, array{0: UserRole}>
     */
    public static function nonSuperAdminRoles(): array
    {
        return [
            'teacher' => [UserRole::Teacher],
            'researcher' => [UserRole::Researcher],
            'student' => [UserRole::Student],
        ];
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function createXlsxFile(array $rows): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'student_test_');
        $xlsxPath = "{$tempPath}.xlsx";

        if (is_file($tempPath)) {
            @unlink($tempPath);
        }

        $writer = new XlsxWriter;
        $writer->openToFile($xlsxPath);

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return $xlsxPath;
    }
}
