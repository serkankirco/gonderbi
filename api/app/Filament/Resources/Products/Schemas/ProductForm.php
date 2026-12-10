<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Filament\Resources\CategoryMaps\Schemas\CategoryMapForm;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Grid::make(1)->columnSpan(2)->schema([
                    Section::make('İçerik')
                        ->description('Başlık ya da açıklamayı elle değiştirirsen metin "Manuel" olur ve importlar ezmez.')
                        ->schema([
                            TextInput::make('title')->label('Başlık')->required()->maxLength(250),
                            RichEditor::make('description')->label('Açıklama')
                                ->toolbarButtons([['bold', 'italic'], ['h3', 'bulletList', 'orderedList'], ['undo', 'redo']]),
                        ]),
                    Section::make('SEO')->collapsible()->schema([
                        TextInput::make('seo_title')->label('SEO başlığı')->maxLength(70)
                            ->helperText('Boşsa ürün başlığı kullanılır. ~60 karakter.'),
                        Textarea::make('seo_description')->label('SEO açıklaması')->rows(2)->maxLength(170),
                        TextInput::make('slug')->label('Adres (slug)')->maxLength(255)
                            ->helperText('Yayındaki ürünün adresini değiştirmek arama sıralamasını bozar.'),
                    ]),
                    Section::make('Görseller')->collapsible()->schema([
                        TextEntry::make('gallery')->hiddenLabel()
                            ->state(fn (?Product $record) => self::gallery($record)),
                    ]),
                ]),
                Grid::make(1)->columnSpan(1)->schema([
                    Section::make('Durum')->schema([
                        Select::make('status')->label('Yayın durumu')->options(ProductStatus::class)->required()->native(false)
                            ->helperText('Yayına almak için: kategori, satılabilir varyant ve özgün metin gerekir.'),
                        TextEntry::make('content_source')->label('Metin kaynağı')->badge(),
                    ]),
                    Section::make('Sınıflandırma')->schema([
                        CategoryMapForm::categorySelect('category_id')->label('Kategori'),
                        Select::make('brand_id')->label('Marka')->relationship('brand', 'name')->searchable()->preload(),
                        TextInput::make('gtin')->label('Barkod (GTIN)')->maxLength(14),
                        TextInput::make('model_code')->label('Model kodu')->maxLength(255),
                    ]),
                    Section::make('Özellikler')->collapsed()->schema([
                        TextEntry::make('attributes_view')->hiddenLabel()
                            ->state(fn (?Product $record) => self::attributes($record)),
                    ]),
                ]),
            ]);
    }

    private static function gallery(?Product $record): HtmlString|string
    {
        $images = $record?->productImages()->get() ?? collect();
        if ($images->isEmpty()) {
            return 'Görsel yok';
        }

        $html = $images->map(function (ProductImage $img) {
            $src = $img->url('thumb') ?? $img->source_url;
            $badge = match ($img->status) {
                ProductImage::DONE => '',
                ProductImage::FAILED => '<span style="color:#dc2626;font-size:11px">hatalı</span>',
                default => '<span style="color:#9ca3af;font-size:11px">indiriliyor</span>',
            };

            return '<a href="'.e($img->url() ?? $img->source_url).'" target="_blank" rel="noopener" style="display:inline-block;margin:0 8px 8px 0;text-align:center">'
                .'<img src="'.e($src).'" loading="lazy" style="width:96px;height:96px;object-fit:contain;background:#fff;border:1px solid #e5e7eb;border-radius:8px"><br>'.$badge.'</a>';
        })->implode('');

        return new HtmlString($html);
    }

    private static function attributes(?Product $record): HtmlString|string
    {
        $attrs = $record?->attributes;
        if (! is_array($attrs) || $attrs === []) {
            return '—';
        }

        return new HtmlString('<dl style="font-size:13px">'.collect($attrs)->map(fn ($v, $k) => '<dt style="color:#6b7280">'.e(is_int($k) ? '•' : $k).'</dt><dd style="margin:0 0 6px">'.e(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE)).'</dd>')->implode('').'</dl>');
    }
}
