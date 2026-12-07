<?php

namespace App\Filament\Resources\Houses\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class HouseForm
{
    private const COUNTRIES = ['DE', 'AT', 'CH', 'IT', 'FR', 'NL', 'ES', 'CZ', 'PL'];

    private const CURRENCIES = ['EUR', 'CHF'];

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('pms.house.sections.master'))->columns(['md' => 2])->schema([
                TextInput::make('name')->label(__('pms.house.fields.name'))->required()->maxLength(150),
                Toggle::make('is_active')->label(__('pms.house.fields.is_active'))
                    ->helperText(__('pms.house.helpers.is_active'))->default(true),
            ]),
            Section::make(__('pms.house.sections.address'))->columns(['md' => 2])->schema([
                TextInput::make('street')->label(__('pms.house.fields.street'))->maxLength(255),
                TextInput::make('zip')->label(__('pms.house.fields.zip'))->maxLength(10),
                TextInput::make('city')->label(__('pms.house.fields.city'))->maxLength(255),
                Select::make('country')->label(__('pms.house.fields.country'))->required()->default('DE')
                    ->options(collect(self::COUNTRIES)->mapWithKeys(fn (string $c) => [$c => __('pms.country.'.$c)])->all()),
            ]),
            Section::make(__('pms.house.sections.tax'))->columns(['md' => 2])->schema([
                TextInput::make('tax_number')->label(__('pms.house.fields.tax_number'))->maxLength(30),
                TextInput::make('vat_id')->label(__('pms.house.fields.vat_id'))->maxLength(20)
                    ->regex('/^[A-Za-z]{2}[A-Za-z0-9]{2,12}$/')
                    ->validationMessages(['regex' => __('validation.custom.vat_id.regex')])
                    ->helperText(__('pms.house.helpers.vat_id'))
                    ->extraInputAttributes(['style' => 'text-transform: uppercase'])
                    ->dehydrateStateUsing(fn (?string $state) => filled($state) ? strtoupper(trim($state)) : null),
            ]),
            Section::make(__('pms.house.sections.operations'))->columns(['md' => 2])->schema([
                Select::make('currency')->label(__('pms.house.fields.currency'))->required()->default('EUR')
                    ->options(collect(self::CURRENCIES)->mapWithKeys(fn (string $c) => [$c => __('pms.currency.'.$c)])->all()),
                Select::make('timezone')->label(__('pms.house.fields.timezone'))->required()->searchable()
                    ->default('Europe/Berlin')
                    ->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list())),
                TimePicker::make('check_in_time')->label(__('pms.house.fields.check_in_time'))
                    ->required()->seconds(false)->format('H:i')->default('15:00'),
                TimePicker::make('check_out_time')->label(__('pms.house.fields.check_out_time'))
                    ->required()->seconds(false)->format('H:i')->default('11:00'),
            ]),
            Section::make(__('pms.house.sections.logo'))->schema([
                FileUpload::make('logo_path')->label(__('pms.house.fields.logo_path'))
                    ->image()->disk('public')->directory('houses/logos')
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                    ->maxSize(2048)
                    ->helperText(__('pms.house.helpers.logo')),
            ]),
        ]);
    }
}
