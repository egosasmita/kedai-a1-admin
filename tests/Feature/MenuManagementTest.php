<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_and_delete_menu_with_discount_and_photo(): void
    {
        config([
            'supabase.url' => 'https://nmoxeeulermflyskfqbz.supabase.co',
            'supabase.secret_key' => 'sb_secret_test',
            'supabase.storage_bucket' => 'Kedai_A1',
        ]);
        Http::fake(fn () => Http::response([], 200));

        $admin = User::factory()->create(['is_admin' => true]);
        $category = Category::create(['name' => 'Minuman']);

        $this->actingAs($admin)
            ->get(route('admin.menus.create'))
            ->assertOk()
            ->assertSee('Tambah menu')
            ->assertSee('role="dialog"', false)
            ->assertDontSee('name="tag"', false);

        $this->post(route('admin.menus.store'), [
            'name' => 'Aren Latte',
            'category_id' => $category->id,
            'description' => 'Espresso dengan susu dan gula aren.',
            'cost_price' => '15000',
            'price' => '28000',
            'discount_price' => '24000',
            'discount_end_time' => now()->addDay()->format('Y-m-d\TH:i'),
            'is_available' => '1',
            'is_featured' => '1',
            'image' => UploadedFile::fake()->createWithContent('aren-latte.png', $this->tinyPng()),
        ])->assertRedirect(route('admin.menus.index'));

        $menu = Menu::where('slug', 'aren-latte')->firstOrFail();
        $this->assertNull($menu->tag);
        $this->assertSame('15000.00', $menu->cost_price);
        $this->assertSame('24000.00', $menu->discount_price);
        $this->assertTrue($menu->is_available);
        $this->assertTrue($menu->is_featured);
        $this->assertStringStartsWith(
            'https://nmoxeeulermflyskfqbz.supabase.co/storage/v1/object/public/Kedai_A1/menus/',
            $menu->image_url,
        );
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && str_contains($request->url(), '/storage/v1/object/Kedai_A1/menus/')
            && $request->hasHeader('Authorization', 'Bearer sb_secret_test'));

        $oldImagePath = $menu->image_url;
        $this->get(route('admin.menus.index'))
            ->assertOk()
            ->assertSee('Daftar menu')
            ->assertSee('Aren Latte')
            ->assertSee('Rp 24.000')
            ->assertSee('<th scope="col">AKSI</th>', false)
            ->assertSee('>Edit</a>', false)
            ->assertDontSee('menu-row-action', false)
            ->assertDontSee('<th scope="col">TAG</th>', false);
        $this->get(route('admin.menus.edit', $menu))
            ->assertOk()
            ->assertSee('Edit menu')
            ->assertSee('role="dialog"', false)
            ->assertSee('name="cost_price"', false)
            ->assertSee('name="price"', false)
            ->assertSee('data-menu-profit', false)
            ->assertDontSee('name="tag"', false);

        $menu->tag = 'LEGACY';
        $menu->save();

        $this->put(route('admin.menus.update', $menu), [
            'name' => 'Aren Latte Spesial',
            'category_id' => $category->id,
            'description' => 'Resep spesial.',
            'cost_price' => '18000',
            'price' => '30000',
            'discount_price' => '',
            'discount_end_time' => '',
            'is_available' => '0',
            'image' => UploadedFile::fake()->createWithContent('aren-latte-baru.png', $this->tinyPng()),
        ])->assertRedirect(route('admin.menus.index'));

        $menu->refresh();
        $this->assertSame('aren-latte-spesial', $menu->slug);
        $this->assertSame('LEGACY', $menu->tag);
        $this->assertSame('18000.00', $menu->cost_price);
        $this->assertNull($menu->discount_price);
        $this->assertFalse($menu->is_available);
        $this->assertNotSame($oldImagePath, $menu->image_url);
        $this->assertStringStartsWith(
            'https://nmoxeeulermflyskfqbz.supabase.co/storage/v1/object/public/Kedai_A1/menus/',
            $menu->image_url,
        );
        $oldObjectPath = 'menus/'.basename((string) parse_url($oldImagePath, PHP_URL_PATH));
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/storage/v1/object/Kedai_A1')
            && $request->data() === ['prefixes' => [$oldObjectPath]]);

        $this->delete(route('admin.menus.destroy', $menu))
            ->assertRedirect(route('admin.menus.index'));

        $this->assertDatabaseMissing('menus', ['id' => $menu->id]);
        Http::assertSentCount(4);
    }

    public function test_discount_must_be_less_than_regular_price_and_have_an_end_time(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $category = Category::create(['name' => 'Makanan']);

        $this->actingAs($admin)
            ->from(route('admin.menus.create'))
            ->post(route('admin.menus.store'), [
                'name' => 'Mie Goreng',
                'category_id' => $category->id,
                'price' => '30000',
                'discount_price' => '30000',
                'is_available' => '1',
            ])
            ->assertRedirect(route('admin.menus.create'))
            ->assertSessionHasErrors(['discount_price', 'discount_end_time']);

        $this->assertDatabaseCount('menus', 0);
    }

    public function test_only_admin_can_access_menu_management(): void
    {
        $employee = User::factory()->create(['is_admin' => false]);

        $this->actingAs($employee)
            ->get(route('admin.menus.index'))
            ->assertForbidden();
    }

    public function test_menu_seeder_populates_sample_menu_items_idempotently(): void
    {
        $this->seed(MenuSeeder::class);
        $this->seed(MenuSeeder::class);

        $this->assertDatabaseCount('categories', 4);
        $this->assertDatabaseCount('menus', 10);
        $this->assertDatabaseHas('menus', [
            'name' => 'Americano',
            'price' => 13000,
            'is_available' => true,
        ]);
        $this->assertDatabaseHas('menus', [
            'name' => 'Nasi Katsu Mentai',
            'price' => 13000,
            'is_available' => true,
        ]);
        $this->assertDatabaseHas('menus', [
            'name' => 'Mineral',
            'price' => 5000,
            'is_available' => true,
        ]);
    }

    public function test_existing_local_menu_images_can_be_moved_to_supabase(): void
    {
        config([
            'supabase.url' => 'https://nmoxeeulermflyskfqbz.supabase.co',
            'supabase.secret_key' => 'sb_secret_test',
            'supabase.storage_bucket' => 'Kedai_A1',
        ]);
        Http::fake(fn () => Http::response([], 200));
        Storage::fake('public');
        Storage::disk('public')->put('menus/old-menu.png', $this->tinyPng());

        $category = Category::create(['name' => 'Minuman']);
        $menu = Menu::create([
            'category_id' => $category->id,
            'name' => 'Menu Lama',
            'slug' => 'menu-lama',
            'description' => 'Menu lama.',
            'price' => 12000,
            'image_url' => 'menus/old-menu.png',
            'is_available' => true,
        ]);

        $this->assertSame(0, Artisan::call('menus:move-images-to-supabase', ['--dry-run' => true]));
        $this->assertSame('menus/old-menu.png', $menu->fresh()->image_url);
        Storage::disk('public')->assertExists('menus/old-menu.png');

        $this->assertSame(0, Artisan::call('menus:move-images-to-supabase'));
        $this->assertStringStartsWith(
            'https://nmoxeeulermflyskfqbz.supabase.co/storage/v1/object/public/Kedai_A1/menus/',
            $menu->fresh()->image_url,
        );
        Storage::disk('public')->assertMissing('menus/old-menu.png');
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && str_contains($request->url(), '/storage/v1/object/Kedai_A1/menus/'));
    }

    private function tinyPng(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC');
    }
}
