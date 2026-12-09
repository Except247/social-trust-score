<?php

declare(strict_types=1);

namespace App\Filament\Resources\SocialPosts\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class SocialPostForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Публикация')
                    ->columns(2)
                    ->schema([
                        TextInput::make('id')
                            ->label('ID в системе')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('external_id')
                            ->label('ID публикации в Twitter')
                            ->disabled(),

                        TextInput::make('canonical_url')
                            ->label('Ссылка на публикацию')
                            ->disabled()
                            ->columnSpanFull(),

                        TextEntry::make('platform.name')
                            ->label('Платформа'),

                        TextInput::make('availability_status')
                            ->label('Статус')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('language')
                            ->label('Язык')
                            ->disabled(),
                    ]),

                Section::make('Автор')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('account.display_name')
                            ->label('Имя автора'),

                        TextEntry::make('account.handle')
                            ->label('Username'),

                        TextEntry::make('account.external_id')
                            ->label('ID аккаунта'),

                        TextEntry::make('account.profile_url')
                            ->label('Профиль')
                            ->url(fn (?string $state): ?string => $state)
                            ->openUrlInNewTab(),

                        TextEntry::make('account.is_official')
                            ->label('Официальный аккаунт')
                            ->badge()
                            ->formatStateUsing(
                                fn ($state): string => $state ? 'Да' : 'Нет'
                            ),
                    ]),

                Section::make('Содержимое')
                    ->schema([
                        TextEntry::make('currentVersion.text')
                            ->label('Текст публикации')
                            ->placeholder('Нет текста')
                            ->columnSpanFull(),
                    ]),

                Section::make('Даты')
                    ->columns(2)
                    ->schema([
                        TextInput::make('published_at')
                            ->label('Дата публикации')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('first_seen_at')
                            ->label('Первое обнаружение')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('last_seen_at')
                            ->label('Последнее обнаружение')
                            ->disabled()
                            ->dehydrated(false),
                    ]),
            ]);
    }
}
