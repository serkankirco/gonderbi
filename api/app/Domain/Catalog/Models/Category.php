<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Materialized path ağacı. path = ata id'leri + kendi id'si, "/" ile ("1/4/12").
 */
class Category extends Model
{
    use HasFactory;

    protected $fillable = ['parent_id', 'name', 'slug', 'position', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (Category $c) {
            $c->slug = $c->slug ?: Str::slug($c->name);
            $c->path ??= '';

            if ($c->exists && $c->parent_id && $c->isDirty('parent_id')) {
                $parentPath = (string) static::whereKey($c->parent_id)->value('path');
                if ($c->parent_id === $c->id || str_starts_with($parentPath.'/', $c->path.'/')) {
                    throw new \DomainException('Kategori kendi alt ağacına taşınamaz.');
                }
            }
        });

        static::saved(function (Category $c) {
            $parentPath = $c->parent_id ? static::whereKey($c->parent_id)->value('path') : null;
            $newPath = $parentPath ? "{$parentPath}/{$c->id}" : (string) $c->id;
            $oldPath = $c->path;

            if ($oldPath === $newPath) {
                return;
            }

            static::whereKey($c->id)->update(['path' => $newPath]);
            $c->path = $newPath;
            $c->syncOriginalAttribute('path');

            // Alt ağacı taşı (yeni path'i prefix olarak yaz)
            if ($oldPath !== '') {
                $prefix = DB::connection()->getPdo()->quote($newPath);
                static::query()->where('path', 'like', "{$oldPath}/%")->update([
                    'path' => DB::raw("{$prefix} || substr(path, ".(strlen($oldPath) + 1).')'),
                ]);
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function scopeDescendantsOf(Builder $q, Category $c): Builder
    {
        return $q->where('path', 'like', "{$c->path}/%");
    }

    public function scopeRoots(Builder $q): Builder
    {
        return $q->whereNull('parent_id');
    }

    /** Vitrin adresi: /{slug}-c-{id} (slug yalnız ebeveyn içinde tekil) */
    public function urlPath(): string
    {
        return "/{$this->slug}-c-{$this->id}";
    }

    /** @return Collection<int,Category> kökten kendisine */
    public function lineage(): Collection
    {
        $ids = array_map('intval', explode('/', (string) $this->path));

        return static::whereIn('id', $ids)->get()->sortBy(fn ($c) => array_search($c->id, $ids))->values();
    }

    /** "Elektronik > Telefon Aksesuarları > Kılıf" */
    public function breadcrumb(string $sep = ' > '): string
    {
        $ids = array_map('intval', explode('/', $this->path));

        return static::whereIn('id', $ids)->get()
            ->sortBy(fn ($c) => array_search($c->id, $ids))
            ->pluck('name')->implode($sep);
    }

    /**
     * Tüm kategoriler için tam yol, tek sorguda: [id => "Ana > Alt > Yaprak"].
     *
     * @return array<int,string>
     */
    public static function breadcrumbOptions(string $sep = ' > '): array
    {
        $all = static::orderBy('path')->get(['id', 'name', 'path']);
        $names = $all->pluck('name', 'id');

        return $all->mapWithKeys(fn ($c) => [
            $c->id => collect(explode('/', $c->path))->map(fn ($id) => $names[(int) $id] ?? '?')->implode($sep),
        ])->all();
    }

    /**
     * "Ana > Alt > Yaprak" yolunu bulur, eksik düğümleri açar. Eşleşme slug ile (büyük/küçük harf farkı önemsiz).
     */
    public static function findOrCreatePath(string $path, string $sep = '>'): self
    {
        $names = array_values(array_filter(array_map('trim', explode($sep, $path)), 'strlen'));
        if ($names === []) {
            throw new \InvalidArgumentException('Boş kategori yolu.');
        }

        $parent = null;
        foreach ($names as $name) {
            $parent = static::firstOrCreate(
                ['parent_id' => $parent?->id, 'slug' => Str::slug($name)],
                ['name' => $name, 'position' => (int) static::where('parent_id', $parent?->id)->max('position') + 1],
            );
        }

        return $parent;
    }
}
