<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_path_is_built_from_ancestors(): void
    {
        $root = Category::create(['name' => 'Elektronik']);
        $child = Category::create(['name' => 'Telefon Aksesuarları', 'parent_id' => $root->id]);
        $leaf = Category::create(['name' => 'Kılıf', 'parent_id' => $child->id]);

        $this->assertSame((string) $root->id, $root->fresh()->path);
        $this->assertSame("{$root->id}/{$child->id}/{$leaf->id}", $leaf->fresh()->path);
        $this->assertSame('telefon-aksesuarlari', $child->slug);
        $this->assertSame('Elektronik > Telefon Aksesuarları > Kılıf', $leaf->fresh()->breadcrumb());
    }

    public function test_moving_a_node_moves_its_subtree(): void
    {
        $a = Category::create(['name' => 'A']);
        $b = Category::create(['name' => 'B']);
        $a1 = Category::create(['name' => 'A1', 'parent_id' => $a->id]);
        $a11 = Category::create(['name' => 'A11', 'parent_id' => $a1->id]);

        $a1->update(['parent_id' => $b->id]);

        $this->assertSame("{$b->id}/{$a1->id}", $a1->fresh()->path);
        $this->assertSame("{$b->id}/{$a1->id}/{$a11->id}", $a11->fresh()->path);
        $this->assertCount(2, Category::descendantsOf($b->fresh())->get());
        $this->assertCount(0, Category::descendantsOf($a->fresh())->get());
    }

    public function test_cannot_move_node_under_its_own_descendant(): void
    {
        $a = Category::create(['name' => 'A']);
        $a1 = Category::create(['name' => 'A1', 'parent_id' => $a->id]);

        $this->expectException(\DomainException::class);
        $a->update(['parent_id' => $a1->id]);
    }
}
