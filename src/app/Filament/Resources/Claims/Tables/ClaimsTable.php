<?php

namespace App\Filament\Resources\Claims\Tables;

use App\Models\Claim;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ClaimsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('normalized_text')
                    ->label('Name')->searchable()
                    ->sortable()
                    ->wrap()
                    ->limit(150),
                TextColumn::make('subjectModel.name')
                    ->label('Subject')
                    ->searchable(),
                TextColumn::make('embedding')
                    ->label('Embedding')
                    ->state(function (Claim $record): string {
                        return is_array($record->embedding)
                            ? count($record->embedding) . ' dimensions'
                            : 'Missing';
                    }),
                TextColumn::make('currentVerification.status')
                    ->label('Status'),
                TextColumn::make('currentVerification.verdict')
                    ->label('Verdict'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('subject_id')
                    ->label('Subject')
                    ->relationship('subjectModel', 'name')
                    ->searchable(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
