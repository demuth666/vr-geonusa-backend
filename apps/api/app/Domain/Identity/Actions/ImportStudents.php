<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Models\StudentProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\StudentSpreadsheetReader;
use App\Domain\School\Models\Classroom;
use App\Domain\School\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImportStudents
{
    private const EMAIL_DOMAIN = 'siswa.geonusa.id';

    public function __construct(
        private readonly StudentSpreadsheetReader $reader,
    ) {}

    /**
     * @return array{
     *     created_count: int,
     *     skipped_count: int,
     *     rows: list<array{
     *         school: string,
     *         classroom: string,
     *         name: string,
     *         student_number: string,
     *         email: string,
     *         password: string,
     *         respondent_code: string,
     *         status: string
     *     }>
     * }
     *
     * @throws ValidationException
     */
    public function handle(
        School $school,
        string $filePath,
        string $originalFilename,
        string $defaultPassword,
    ): array {
        $parsedRows = $this->reader->read($filePath, $originalFilename);

        return DB::transaction(function () use ($school, $parsedRows, $defaultPassword): array {
            $classroomsByKey = $this->loadSchoolClassrooms($school);
            $existingMembersByClassroom = $this->loadExistingClassroomMembers($school);
            $usedEmails = $this->loadUsedEmails();
            $usedStudentNumbers = $this->loadUsedStudentNumbers($school);
            $studentNumberSequences = [];

            $createdCount = 0;
            $skippedCount = 0;
            $recapRows = [];

            foreach ($parsedRows as $entry) {
                $classroomName = $entry['classroom'];
                $studentName = $entry['name'];
                $classroomKey = $this->normalizeKey($classroomName);

                $classroom = $classroomsByKey[$classroomKey] ?? null;

                if ($classroom === null) {
                    $classroom = Classroom::create([
                        'school_id' => $school->id,
                        'name' => $classroomName,
                    ]);
                    $classroomsByKey[$classroomKey] = $classroom;
                    $existingMembersByClassroom[$classroom->id] = [];
                }

                $studentNameKey = $this->normalizeKey($studentName);
                $existingMember = $existingMembersByClassroom[$classroom->id][$studentNameKey] ?? null;

                if ($existingMember !== null) {
                    $skippedCount++;
                    $recapRows[] = [
                        'school' => $school->name,
                        'classroom' => $classroom->name,
                        'name' => $existingMember['name'],
                        'student_number' => $existingMember['student_number'],
                        'email' => $existingMember['email'],
                        'password' => '',
                        'respondent_code' => $existingMember['respondent_code'],
                        'status' => 'Dilewati (sudah ada)',
                    ];

                    continue;
                }

                $email = $this->generateUniqueEmail($studentName, $usedEmails);
                $studentNumber = $this->generateUniqueStudentNumber(
                    $classroom->name,
                    $usedStudentNumbers,
                    $studentNumberSequences,
                );

                $user = User::create([
                    'email' => $email,
                    'password' => $defaultPassword,
                    'role' => UserRole::Student,
                ]);

                $profile = StudentProfile::create([
                    'user_id' => $user->id,
                    'school_id' => $school->id,
                    'name' => $studentName,
                    'student_number' => $studentNumber,
                ]);

                $classroom->studentProfiles()->syncWithoutDetaching([$profile->id]);

                $respondentCode = (string) ($profile->researchParticipants()->value('respondent_code') ?? '');

                $existingMembersByClassroom[$classroom->id][$studentNameKey] = [
                    'name' => $profile->name,
                    'student_number' => $profile->student_number,
                    'email' => $user->email,
                    'respondent_code' => $respondentCode,
                ];

                $createdCount++;
                $recapRows[] = [
                    'school' => $school->name,
                    'classroom' => $classroom->name,
                    'name' => $profile->name,
                    'student_number' => $profile->student_number,
                    'email' => $user->email,
                    'password' => $defaultPassword,
                    'respondent_code' => $respondentCode,
                    'status' => 'Dibuat',
                ];
            }

            return [
                'created_count' => $createdCount,
                'skipped_count' => $skippedCount,
                'rows' => $recapRows,
            ];
        });
    }

    /**
     * @param  list<array{
     *     school: string,
     *     classroom: string,
     *     name: string,
     *     student_number: string,
     *     email: string,
     *     password: string,
     *     respondent_code: string,
     *     status: string
     * }>  $rows
     */
    public function buildRecapCsv(array $rows): string
    {
        return $this->encodeCsv(
            ['Sekolah', 'Kelas', 'Nama', 'Nomor Siswa', 'Email', 'Kata Sandi', 'Kode Responden', 'Status'],
            array_map(
                fn (array $row): array => [
                    $row['school'],
                    $row['classroom'],
                    $row['name'],
                    $row['student_number'],
                    $row['email'],
                    $row['password'],
                    $row['respondent_code'],
                    $row['status'],
                ],
                $rows,
            ),
        );
    }

    public function buildTemplateCsv(): string
    {
        return $this->encodeCsv(
            ['kelas', 'nama'],
            [
                ['VII A', 'Ahmad Fauzi'],
                ['VII A', 'Siti Aminah'],
                ['VIII B', 'Budi Santoso'],
            ],
        );
    }

    /**
     * @return array<string, Classroom>
     */
    private function loadSchoolClassrooms(School $school): array
    {
        $map = [];

        foreach ($school->classrooms()->orderBy('id')->get() as $classroom) {
            $map[$this->normalizeKey($classroom->name)] = $classroom;
        }

        return $map;
    }

    /**
     * @return array<int, array<string, array{name: string, student_number: string, email: string, respondent_code: string}>>
     */
    private function loadExistingClassroomMembers(School $school): array
    {
        $map = [];

        $classrooms = $school->classrooms()
            ->with(['studentProfiles.user', 'studentProfiles.researchParticipants'])
            ->get();

        foreach ($classrooms as $classroom) {
            $map[$classroom->id] = [];

            foreach ($classroom->studentProfiles as $profile) {
                $map[$classroom->id][$this->normalizeKey($profile->name)] = [
                    'name' => $profile->name,
                    'student_number' => $profile->student_number,
                    'email' => (string) ($profile->user?->email ?? ''),
                    'respondent_code' => (string) ($profile->researchParticipants->first()?->respondent_code ?? ''),
                ];
            }
        }

        return $map;
    }

    /**
     * @return array<string, true>
     */
    private function loadUsedEmails(): array
    {
        return User::query()
            ->pluck('email')
            ->mapWithKeys(fn (string $email): array => [mb_strtolower($email) => true])
            ->all();
    }

    /**
     * @return array<string, true>
     */
    private function loadUsedStudentNumbers(School $school): array
    {
        return StudentProfile::query()
            ->where('school_id', $school->id)
            ->pluck('student_number')
            ->mapWithKeys(fn (string $number): array => [mb_strtolower($number) => true])
            ->all();
    }

    /**
     * @param  array<string, true>  $usedEmails
     */
    private function generateUniqueEmail(string $studentName, array &$usedEmails): string
    {
        $localBase = Str::slug($studentName, '.');
        $localBase = $localBase !== '' ? substr($localBase, 0, 180) : 'siswa';

        $candidate = "{$localBase}@".self::EMAIL_DOMAIN;
        $suffix = 2;

        while (isset($usedEmails[mb_strtolower($candidate)])) {
            $candidate = "{$localBase}.{$suffix}@".self::EMAIL_DOMAIN;
            $suffix++;
        }

        $usedEmails[mb_strtolower($candidate)] = true;

        return $candidate;
    }

    /**
     * @param  array<string, true>  $usedStudentNumbers
     * @param  array<string, int>  $sequences
     */
    private function generateUniqueStudentNumber(
        string $classroomName,
        array &$usedStudentNumbers,
        array &$sequences,
    ): string {
        $prefix = Str::upper(Str::slug($classroomName, ''));
        $prefix = $prefix !== '' ? substr($prefix, 0, 12) : 'SIS';
        $sequence = $sequences[$prefix] ?? 1;

        do {
            $candidate = sprintf('%s-%03d', $prefix, $sequence);
            $sequence++;
        } while (isset($usedStudentNumbers[mb_strtolower($candidate)]));

        $sequences[$prefix] = $sequence;
        $usedStudentNumbers[mb_strtolower($candidate)] = true;

        return $candidate;
    }

    private function normalizeKey(string $value): string
    {
        return Str::of($value)->lower()->squish()->toString();
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    private function encodeCsv(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+b');

        try {
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers);

            foreach ($rows as $row) {
                fputcsv($stream, $row);
            }

            rewind($stream);

            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }
}
