<?php

namespace App\Filament\Resources\PanoramaLinks;

use App\Domain\Heritage\Models\PanoramaLink;
use App\Domain\Heritage\Models\PanoramaNode;
use App\Filament\Resources\PanoramaLinks\Pages\ManagePanoramaLinks;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class PanoramaLinkResource extends Resource
{
    protected static ?string $model = PanoramaLink::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static string|\UnitEnum|null $navigationGroup = 'Konten Warisan Budaya';

    protected static ?string $modelLabel = 'Tautan Panorama';

    protected static ?string $pluralModelLabel = 'Tautan Panorama';

    protected static ?string $recordTitleAttribute = 'label';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('source_node_id')
                ->label('Titik Sumber')
                ->relationship('sourceNode', 'name')
                ->required()
                ->searchable()
                ->preload()
                ->live(),
            Select::make('target_node_id')
                ->label('Titik Tujuan')
                ->relationship('targetNode', 'name')
                ->required()
                ->searchable()
                ->preload()
                ->live()
                ->disableOptionWhen(fn (string $value, Get $get): bool => (string) $value === (string) $get('source_node_id'))
                ->unique(
                    table: PanoramaLink::class,
                    column: 'target_node_id',
                    ignoreRecord: true,
                    modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule
                        ->where('source_node_id', $get('source_node_id')),
                ),
            View::make('filament.panorama-links.panorama-picker')
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => filled($get('source_node_id')))
                ->viewData(function (Get $get, Component $component, ?PanoramaLink $record): array {
                    $sourceNodeId = $get('source_node_id');
                    $sourceNode = filled($sourceNodeId)
                        ? PanoramaNode::query()->with('outgoingLinks.targetNode')->find($sourceNodeId)
                        : null;
                    $targetNodeId = $get('target_node_id');
                    $targetName = filled($targetNodeId)
                        ? PanoramaNode::query()->whereKey($targetNodeId)->value('name')
                        : null;

                    $existingLinks = $sourceNode?->outgoingLinks
                        ->reject(fn (PanoramaLink $link): bool => $record !== null && $link->id === $record->id)
                        ->map(fn (PanoramaLink $link): array => [
                            'id' => $link->id,
                            'label' => $link->label,
                            'yaw' => (float) $link->yaw,
                            'pitch' => (float) $link->pitch,
                            'target_name' => $link->targetNode?->name,
                        ])
                        ->values()
                        ->all() ?? [];

                    return [
                        'panoramaUrl' => $sourceNode?->panoramaUrl(),
                        'sourceName' => $sourceNode?->name ?? '',
                        'targetName' => $targetName,
                        'existingLinks' => $existingLinks,
                        'yawStatePath' => $component->resolveRelativeStatePath('yaw'),
                        'pitchStatePath' => $component->resolveRelativeStatePath('pitch'),
                        'labelStatePath' => $component->resolveRelativeStatePath('label'),
                    ];
                }),
            TextInput::make('label')
                ->label('Label')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            TextInput::make('yaw')
                ->label('Sudut Horizontal (Yaw)')
                ->required()
                ->numeric()
                ->default(0)
                ->minValue(-180)
                ->maxValue(180)
                ->step(0.001),
            TextInput::make('pitch')
                ->label('Sudut Vertikal (Pitch)')
                ->required()
                ->numeric()
                ->default(0)
                ->minValue(-90)
                ->maxValue(90)
                ->step(0.001),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sourceNode.name')
                    ->label('Sumber')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('targetNode.name')
                    ->label('Tujuan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('label')
                    ->label('Label')
                    ->searchable(),
                TextColumn::make('yaw')
                    ->label('Yaw')
                    ->numeric(decimalPlaces: 3),
                TextColumn::make('pitch')
                    ->label('Pitch')
                    ->numeric(decimalPlaces: 3),
            ])
            ->recordActions([
                EditAction::make()->modalWidth(Width::FiveExtraLarge),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePanoramaLinks::route('/'),
        ];
    }
}
