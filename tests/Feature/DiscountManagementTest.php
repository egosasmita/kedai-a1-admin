<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_a_menu_discount_without_editing_the_menu(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $category = Category::create(['name' => 'Minuman']);
        $menu = Menu::create([
            'category_id' => $category->id,
            'name' => 'Aren Latte',
            'slug' => 'aren-latte',
            'description' => '',
            'price' => 28000,
            'is_available' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.discounts.index'))
            ->assertOk()
            ->assertSee('Kelola Diskon')
            ->assertSee('Aren Latte');

        $this->patch(route('admin.discounts.update', $menu), [
            'discount_price' => '24000',
            'discount_end_time' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertRedirect(route('admin.discounts.index'));

        $menu->refresh();
        $this->assertSame(28000, $menu->price);
        $this->assertSame('24000.00', $menu->discount_price);
        $this->assertNotNull($menu->discount_end_time);

        $this->delete(route('admin.discounts.destroy', $menu))
            ->assertRedirect(route('admin.discounts.index'));

        $menu->refresh();
        $this->assertNull($menu->discount_price);
        $this->assertNull($menu->discount_end_time);
    }

    public function test_discount_price_must_be_less_than_menu_price(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $category = Category::create(['name' => 'Makanan']);
        $menu = Menu::create([
            'category_id' => $category->id,
            'name' => 'Nasi Goreng',
            'slug' => 'nasi-goreng',
            'description' => '',
            'price' => 30000,
            'is_available' => true,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.discounts.index'))
            ->patch(route('admin.discounts.update', $menu), [
                'discount_price' => '30000',
                'discount_end_time' => now()->addDay()->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect(route('admin.discounts.index'))
            ->assertSessionHasErrors('discount_price');

        $this->assertNull($menu->fresh()->discount_price);
    }

    public function test_admin_can_apply_one_percentage_discount_to_selected_menus(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $category = Category::create(['name' => 'Minuman']);
        $firstMenu = $this->createMenu($category, 'Kopi Susu', 20000);
        $secondMenu = $this->createMenu($category, 'Matcha Latte', 32000);
        $unselectedMenu = $this->createMenu($category, 'Teh Lemon', 12000);
        $endTime = now()->addDays(3)->format('Y-m-d\TH:i');

        $this->actingAs($admin)
            ->post(route('admin.discounts.bulk'), [
                'menu_ids' => [$firstMenu->id, $secondMenu->id],
                'discount_percent' => '12.5',
                'discount_end_time' => $endTime,
            ])
            ->assertRedirect(route('admin.discounts.index'))
            ->assertSessionHas('status', 'Diskon 12.5% berhasil diterapkan pada 2 menu.');

        $this->assertSame('17500.00', $firstMenu->fresh()->discount_price);
        $this->assertSame('28000.00', $secondMenu->fresh()->discount_price);
        $this->assertNull($unselectedMenu->fresh()->discount_price);
        $this->assertNotNull($firstMenu->fresh()->discount_end_time);
        $this->assertNotNull($secondMenu->fresh()->discount_end_time);
    }

    public function test_bulk_discount_rolls_back_if_it_cannot_make_a_valid_price_for_every_menu(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $category = Category::create(['name' => 'Lainnya']);
        $regularMenu = $this->createMenu($category, 'Kopi', 20000);
        $smallPriceMenu = $this->createMenu($category, 'Air Mineral Mini', 0.01);

        $this->actingAs($admin)
            ->from(route('admin.discounts.index'))
            ->post(route('admin.discounts.bulk'), [
                'menu_ids' => [$regularMenu->id, $smallPriceMenu->id],
                'discount_percent' => '1',
                'discount_end_time' => now()->addDay()->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect(route('admin.discounts.index'))
            ->assertSessionHasErrors('discount_percent');

        $this->assertNull($regularMenu->fresh()->discount_price);
        $this->assertNull($smallPriceMenu->fresh()->discount_price);
    }

    public function test_admin_can_remove_discounts_from_multiple_selected_menus(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $category = Category::create(['name' => 'Makanan']);
        $firstMenu = $this->createMenu($category, 'Roti Bakar', 18000);
        $secondMenu = $this->createMenu($category, 'Pisang Goreng', 15000);
        $menuWithoutDiscount = $this->createMenu($category, 'Singkong Goreng', 12000);
        $endTime = now()->addDay();

        $firstMenu->update(['discount_price' => 15000, 'discount_end_time' => $endTime]);
        $secondMenu->update(['discount_price' => 12000, 'discount_end_time' => $endTime]);

        $this->actingAs($admin)
            ->post(route('admin.discounts.bulk'), [
                'action' => 'remove',
                'menu_ids' => [$firstMenu->id, $secondMenu->id, $menuWithoutDiscount->id],
            ])
            ->assertRedirect(route('admin.discounts.index'))
            ->assertSessionHas('status', 'Diskon berhasil dihapus dari 2 menu.');

        $this->assertNull($firstMenu->fresh()->discount_price);
        $this->assertNull($firstMenu->fresh()->discount_end_time);
        $this->assertNull($secondMenu->fresh()->discount_price);
        $this->assertNull($secondMenu->fresh()->discount_end_time);
        $this->assertNull($menuWithoutDiscount->fresh()->discount_price);
    }

    private function createMenu(Category $category, string $name, float $price): Menu
    {
        return Menu::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => str($name)->slug(),
            'description' => '',
            'price' => $price,
            'is_available' => true,
        ]);
    }
}
