<?php

namespace App\Filament\Resources\Students\Pages;

use App\Domain\Identity\Actions\ImportStudents;
use App\Domain\School\Models\School;
use App\Filament\Resources\Students\StudentResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageStudents extends ManageRecords
{
    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadTemplate')
                ->label('Unduh Template')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->authorize('create')
                ->action(function (): StreamedResponse {
                    $csv = app(ImportStudents::class)->buildTemplateCsv();

                    return response()->streamDownload(
                        function () use ($csv): void {
                            echo $csv;
                        },
                        'template-import-siswa.csv',
                        ['Content-Type' => 'text/csv; charset=UTF-8'],
                    );
                }),
            Action::make('import')
                ->label('Import Siswa')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->authorize('create')
                ->modalHeading('Import Data Siswa')
                ->modalDescription('Unggah file CSV (.csv) atau Excel (.xlsx) dengan kolom "kelas" dan "nama". Akun login dan nomor siswa dibuat otomatis, lalu rekap akun akan langsung diunduh.')
                ->modalSubmitActionLabel('Import & Unduh Rekap')
                ->schema([
                    Select::make('school_id')
                        ->label('Sekolah (SMP)')
                        ->options(fn (): array => School::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->preload()
                        ->required()
                        ->createOptionForm([
                            TextInput::make('name')
                                ->label('Nama Sekolah')
                                ->required()
                                ->maxLength(255),
                        ])
                        ->createOptionUsing(fn (array $data): int => School::create([
                            'name' => trim((string) $data['name']),
                        ])->id),
                    TextInput::make('default_password')
                        ->label('Kata Sandi Bawaan')
                        ->password()
                        ->revealable()
                        ->required()
                        ->minLength(8)
                        ->maxLength(72)
                        ->helperText('Dipakai untuk login semua akun siswa baru yang dibuat dari import ini (minimal 8 karakter).'),
                    FileUpload::make('file')
                        ->label('File Data Siswa (CSV / Excel)')
                        ->required()
                        ->storeFiles(false)
                        ->acceptedFileTypes([
                            'text/csv',
                            'text/plain',
                            'application/csv',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->maxSize(5120)
                        ->helperText('Wajib memiliki header kolom "kelas" dan "nama".'),
                ])
                ->action(function (array $data, Action $action): ?StreamedResponse {
                    $school = School::query()->findOrFail((int) $data['school_id']);
                    $uploadedFile = $data['file'];

                    if (! $uploadedFile instanceof UploadedFile) {
                        Notification::make()
                            ->danger()
                            ->title('Import siswa gagal')
                            ->body('File import tidak valid.')
                            ->send();
                        $action->halt();

                        return null;
                    }

                    [$path, $temporaryCopy] = $this->resolveReadableFilePath($uploadedFile);

                    try {
                        $result = app(ImportStudents::class)->handle(
                            school: $school,
                            filePath: $path,
                            originalFilename: $uploadedFile->getClientOriginalName(),
                            defaultPassword: (string) $data['default_password'],
                        );
                    } catch (ValidationException $exception) {
                        $firstMessage = collect($exception->errors())->flatten()->first()
                            ?? 'Format file import tidak valid.';

                        Notification::make()
                            ->danger()
                            ->title('Import siswa gagal')
                            ->body((string) $firstMessage)
                            ->send();
                        $action->halt();

                        return null;
                    } finally {
                        if ($temporaryCopy !== null && is_file($temporaryCopy)) {
                            @unlink($temporaryCopy);
                        }
                    }

                    $csv = app(ImportStudents::class)->buildRecapCsv($result['rows']);
                    $filename = 'rekap-akun-siswa-'.now()->format('Ymd-His').'.csv';

                    Notification::make()
                        ->success()
                        ->title('Import siswa selesai')
                        ->body("{$result['created_count']} siswa dibuat, {$result['skipped_count']} dilewati.")
                        ->send();

                    return response()->streamDownload(
                        function () use ($csv): void {
                            echo $csv;
                        },
                        $filename,
                        ['Content-Type' => 'text/csv; charset=UTF-8'],
                    );
                }),
            CreateAction::make()->databaseTransaction(),
        ];
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    private function resolveReadableFilePath(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();

        if (is_string($realPath) && $realPath !== '' && is_file($realPath) && is_readable($realPath)) {
            return [$realPath, null];
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $tempPath = tempnam(sys_get_temp_dir(), 'student_import_');
        $targetPath = $extension !== '' ? "{$tempPath}.{$extension}" : $tempPath;

        if ($targetPath !== $tempPath && is_file($tempPath)) {
            @unlink($tempPath);
        }

        $stream = fopen($targetPath, 'wb');
        $source = $file->readStream();

        if (is_resource($stream) && is_resource($source)) {
            stream_copy_to_stream($source, $stream);
        }

        if (is_resource($source)) {
            fclose($source);
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        return [$targetPath, $targetPath];
    }
}
