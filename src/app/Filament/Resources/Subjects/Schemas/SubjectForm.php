<?php

namespace App\Filament\Resources\Subjects\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SubjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('normalized_name')
                    ->required(),
                Section::make('Официальные источники')
                    ->description('Официальные аккаунты, связанные с этим Subject.')
                    ->statePath('official_sources')
                    ->schema([
                        Repeater::make('twitter')
                            ->label('Twitter / X')
                            ->schema([
                                TextInput::make('url')
                                    ->label('Ссылка на профиль')
                                    ->placeholder('https://x.com/username')
                                    ->url()
                                    ->required()
                                    ->rule(
                                        'regex:~^https://(?:x\.com|twitter\.com)/[A-Za-z0-9_]{1,15}/?$~i'
                                    ),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Добавить источник')
                            ->reorderable()
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
