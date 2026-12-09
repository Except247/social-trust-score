<?php

namespace App\Filament\Resources\Claims\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class ClaimForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('normalized_text')
                    ->columnSpanFull(),
                TextInput::make('embedding'),
                Select::make('current_verification_id')
                    ->relationship('currentVerification', 'id'),
                Select::make('subject_id')
                    ->relationship('subjectModel', 'name')
                    ->searchable(),
            ]);
    }
}
