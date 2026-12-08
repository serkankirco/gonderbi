<?php

namespace App\Domain\Import\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ImportStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
    case NeedsReview = 'needs_review';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Bekliyor',
            self::Running => 'Çalışıyor',
            self::Completed => 'Tamamlandı',
            self::Failed => 'Hata',
            self::NeedsReview => 'İnceleme gerekli',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Running => 'info',
            self::Completed => 'success',
            self::Failed => 'danger',
            self::NeedsReview => 'warning',
        };
    }
}
