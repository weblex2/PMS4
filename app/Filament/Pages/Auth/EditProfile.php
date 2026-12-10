<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Pages\ApiTokens;
use App\Support\I18n\Languages;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('first_name')->label(__('pms.profile.fields.first_name'))->required()->maxLength(255),
            $this->getNameFormComponent()->label(__('pms.profile.fields.name')),
            $this->getEmailFormComponent()->label(__('pms.profile.fields.email')),
            Select::make('locale')
                ->label(__('pms.profile.fields.language'))
                ->options(fn (): array => Languages::active())
                ->required()
                ->in(fn (): array => Languages::activeCodes())
                ->helperText(__('pms.profile.helpers.language')),
            $this->getPasswordFormComponent()
                ->label(__('pms.profile.fields.password'))
                ->helperText(__('pms.profile.helpers.password')),
            $this->getPasswordConfirmationFormComponent()->label(__('pms.profile.fields.password_confirmation')),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('apiTokens')->label(__('pms.api_token.heading'))->color('gray')
                ->url(ApiTokens::getUrl()),
        ];
    }

    protected function afterSave(): void
    {
        // Neue Sprache sofort setzen, damit die Erfolgsmeldung bereits in ihr erscheint.
        $locale = $this->getUser()->locale;

        if (in_array($locale, Languages::activeCodes(), true)) {
            app()->setLocale($locale);
            Carbon::setLocale($locale);
        }
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.profile.actions.save'));
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return __('pms.profile.notifications.saved.title');
    }

    protected function getRedirectUrl(): ?string
    {
        return static::getUrl();
    }

    public function getTitle(): string|Htmlable
    {
        return __('pms.profile.heading');
    }

    public function getHeading(): string|Htmlable
    {
        return __('pms.profile.heading');
    }
}
