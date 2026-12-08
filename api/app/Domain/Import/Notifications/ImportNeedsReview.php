<?php

namespace App\Domain\Import\Notifications;

use App\Domain\Import\Models\ImportRun;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

class ImportNeedsReview extends Notification
{
    public function __construct(public ImportRun $run) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title('Import incelemede: '.$this->run->feed?->supplier?->name)
            ->body($this->run->error_message)
            ->danger()
            ->getDatabaseMessage();
    }
}
