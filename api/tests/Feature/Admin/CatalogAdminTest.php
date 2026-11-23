<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Filament\Resources\Brands\Pages\CreateBrand;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function admin(): User
    {
        return tap(User::factory()->create())->assignRole('admin');
    }

    public function test_user_without_role_cannot_access_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_panel_roles_can_access(): void
    {
        foreach (RoleSeeder::ROLES as $role) {
            $u = tap(User::factory()->create())->assignRole($role);
            $this->actingAs($u)->get('/admin/categories')->assertOk();
        }
    }

    public function test_category_list_shows_full_path(): void
    {
        $root = Category::create(['name' => 'Elektronik']);
        $leaf = Category::create(['name' => 'Kılıf', 'parent_id' => $root->id]);

        $this->actingAs($this->admin());
        Livewire::test(ListCategories::class)
            ->assertCanSeeTableRecords([$root, $leaf])
            ->assertSee('Elektronik › Kılıf');
    }

    public function test_create_child_category(): void
    {
        $root = Category::create(['name' => 'Ev & Yaşam']);

        $this->actingAs($this->admin());
        Livewire::test(CreateCategory::class)
            ->fillForm(['parent_id' => $root->id, 'name' => 'Mutfak', 'slug' => 'mutfak', 'position' => 1, 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $child = Category::where('slug', 'mutfak')->firstOrFail();
        $this->assertSame("{$root->id}/{$child->id}", $child->path);
    }

    public function test_slug_unique_within_same_parent_only(): void
    {
        $a = Category::create(['name' => 'Kadın']);
        $b = Category::create(['name' => 'Erkek']);
        Category::create(['name' => 'Tişört', 'parent_id' => $a->id]);

        $this->actingAs($this->admin());

        Livewire::test(CreateCategory::class)
            ->fillForm(['parent_id' => $b->id, 'name' => 'Tişört', 'slug' => 'tisort'])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreateCategory::class)
            ->fillForm(['parent_id' => $a->id, 'name' => 'Tişört', 'slug' => 'tisort'])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);
    }

    public function test_brand_crud(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(CreateBrand::class)
            ->fillForm(['name' => 'Anker', 'slug' => 'anker'])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(ListBrands::class)->assertCanSeeTableRecords(Brand::all());

        Livewire::test(CreateBrand::class)
            ->fillForm(['name' => 'Anker 2', 'slug' => 'anker'])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);
    }
}
