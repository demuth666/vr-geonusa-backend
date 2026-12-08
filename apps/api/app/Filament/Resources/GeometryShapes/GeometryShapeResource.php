<?php

namespace App\Filament\Resources\GeometryShapes;

use App\Domain\Geometry\Models\GeometryShape;
use App\Filament\Resources\GeometryShapes\Pages\ManageGeometryShapes;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GeometryShapeResource extends Resource
{
    protected static ?string $model = GeometryShape::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|\UnitEnum|null $navigationGroup = 'Konten Geometri';

    protected static ?string $modelLabel = 'Bentuk Geometri';

    protected static ?string $pluralModelLabel = 'Bentuk Geometri';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nama')
                ->required()
                ->maxLength(255)
                ->helperText('Slug unik dibuat otomatis saat disimpan.'),
            TextInput::make('diagram_image_url')
                ->label('Path / URL Diagram')
                ->maxLength(255)
                ->placeholder('images/geometry-shapes/kubus.png')
                ->helperText('Path relatif di public/images/... atau URL penuh gambar bangun ruang.'),
            Textarea::make('description')
                ->label('Deskripsi Singkat')
                ->rows(3)
                ->columnSpanFull(),
            Section::make('Materi Belajar & Rumus')
                ->description('Ditampilkan saat siswa mengklik Pelajari pada titik bentuk geometri.')
                ->collapsible()
                ->collapsed()
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('study_material.diagram_caption')
                        ->label('Keterangan Diagram')
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Textarea::make('study_material.definition')
                        ->label('Definisi Lengkap')
                        ->rows(4)
                        ->columnSpanFull(),
                    TextInput::make('study_material.elements.faces')
                        ->label('Jumlah Sisi')
                        ->numeric()
                        ->minValue(0),
                    TextInput::make('study_material.elements.edges')
                        ->label('Jumlah Rusuk')
                        ->numeric()
                        ->minValue(0),
                    TextInput::make('study_material.elements.vertices')
                        ->label('Jumlah Titik Sudut / Puncak')
                        ->numeric()
                        ->minValue(0),
                    TextInput::make('study_material.elements.vertices_label')
                        ->label('Label Titik Sudut')
                        ->placeholder('titik sudut'),
                    TextInput::make('study_material.elements.summary')
                        ->label('Ringkasan Unsur (Sisi · Rusuk · Titik)')
                        ->placeholder('6 · 12 · 8')
                        ->columnSpanFull(),
                    Textarea::make('study_material.surface_area.explanation')
                        ->label('Penjelasan Luas Permukaan (L)')
                        ->rows(2)
                        ->columnSpanFull(),
                    TextInput::make('study_material.surface_area.formula')
                        ->label('Rumus Luas Permukaan')
                        ->maxLength(255),
                    TextInput::make('study_material.surface_area.short_formula')
                        ->label('Rumus Ringkas L')
                        ->maxLength(255),
                    TextInput::make('study_material.surface_area.latex')
                        ->label('LaTeX Luas Permukaan')
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Repeater::make('study_material.surface_area.variants')
                        ->label('Variasi Luas Permukaan (mis. tanpa tutup / berongga)')
                        ->defaultItems(0)
                        ->columns(2)
                        ->columnSpanFull()
                        ->schema([
                            TextInput::make('label')
                                ->label('Label')
                                ->required()
                                ->columnSpanFull(),
                            TextInput::make('formula')
                                ->label('Rumus')
                                ->required(),
                            TextInput::make('latex')
                                ->label('LaTeX'),
                            Textarea::make('explanation')
                                ->label('Penjelasan')
                                ->rows(2)
                                ->columnSpanFull(),
                        ]),
                    Textarea::make('study_material.volume.explanation')
                        ->label('Penjelasan Volume (V)')
                        ->rows(2)
                        ->columnSpanFull(),
                    TextInput::make('study_material.volume.formula')
                        ->label('Rumus Volume')
                        ->maxLength(255),
                    TextInput::make('study_material.volume.short_formula')
                        ->label('Rumus Ringkas V')
                        ->maxLength(255),
                    TextInput::make('study_material.volume.latex')
                        ->label('LaTeX Volume')
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Repeater::make('study_material.prerequisites')
                        ->label('Rumus Pendukung (mis. garis pelukis / luas alas)')
                        ->defaultItems(0)
                        ->columns(2)
                        ->columnSpanFull()
                        ->schema([
                            TextInput::make('label')
                                ->label('Label')
                                ->required()
                                ->columnSpanFull(),
                            Textarea::make('explanation')
                                ->label('Penjelasan')
                                ->rows(2)
                                ->columnSpanFull(),
                            TextInput::make('formula')
                                ->label('Rumus')
                                ->required(),
                            TextInput::make('latex')
                                ->label('LaTeX'),
                        ]),
                    Repeater::make('study_material.symbols')
                        ->label('Keterangan Simbol')
                        ->defaultItems(0)
                        ->columns(2)
                        ->columnSpanFull()
                        ->schema([
                            TextInput::make('symbol')
                                ->label('Simbol')
                                ->required(),
                            TextInput::make('meaning')
                                ->label('Arti')
                                ->required(),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable(),
                TextColumn::make('study_material.surface_area.short_formula')
                    ->label('Luas Permukaan (L)')
                    ->placeholder('-'),
                TextColumn::make('study_material.volume.short_formula')
                    ->label('Volume (V)')
                    ->placeholder('-'),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageGeometryShapes::route('/'),
        ];
    }
}
