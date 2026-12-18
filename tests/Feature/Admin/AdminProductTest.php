<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

class AdminProductTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    /** @var list<string> */
    private array $tmpFiles = [];

    protected function tearDown(): void
    {
        foreach (ProductImage::query()->pluck('filename') as $filename) {
            @unlink(public_path('uploads/'.$filename));
        }
        foreach ($this->tmpFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    public function test_toggle_ignores_referer_and_returns_to_product_list(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $product = Product::factory()->create(['category_id' => Category::factory()->create()->id]);

        $this->withHeader('Referer', 'https://evil.example/phish')
            ->post(route('admin.product_toggle', ['pid' => $product->id]))
            ->assertRedirect(route('admin.products'));

        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_php_file_disguised_as_jpg_is_rejected(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'totp_enabled' => true]);
        $this->signIn($admin);
        $product = Product::factory()->create(['category_id' => Category::factory()->create()->id]);

        $shell = $this->upload('shell.jpg', "<?php echo 'x'; ?>");

        $this->post(route('admin.product_update', ['pid' => $product->id]), $this->payload($product, ['images' => [$shell]]))
            ->assertRedirect();

        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_valid_png_is_reencoded_to_webp(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $product = Product::factory()->create(['category_id' => Category::factory()->create()->id]);

        $png = $this->upload('anh.png', $this->pngBytes(20, 20));

        $this->post(route('admin.product_update', ['pid' => $product->id]), $this->payload($product, ['images' => [$png]]))
            ->assertRedirect();
        $image = ProductImage::query()->where('product_id', $product->id)->sole();
        $this->assertStringEndsWith('.webp', $image->filename);

        $bytes = file_get_contents(public_path('uploads/'.$image->filename));
        $this->assertSame('RIFF', substr($bytes, 0, 4));
        $this->assertSame('WEBP', substr($bytes, 8, 4));
    }

    public function test_decompression_bomb_dimensions_are_rejected(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $product = Product::factory()->create(['category_id' => Category::factory()->create()->id]);

        // IHDR: width ở byte 16, height ở byte 20 (big-endian). 10000 x 10000 = 100 triệu pixel > giới hạn.
        $bomb = substr_replace($this->pngBytes(1, 1), pack('NN', 10000, 10000), 16, 8);
        $file = $this->upload('bomb.png', $bomb);

        $this->post(route('admin.product_update', ['pid' => $product->id]), $this->payload($product, ['images' => [$file]]))
            ->assertRedirect();

        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_more_than_six_images_are_rejected(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $product = Product::factory()->create(['category_id' => Category::factory()->create()->id]);

        $files = [];
        for ($i = 0; $i < 7; $i++) {
            $files[] = $this->upload("anh{$i}.png", $this->pngBytes(4, 4));
        }

        $this->post(route('admin.product_update', ['pid' => $product->id]), $this->payload($product, ['images' => $files]))
            ->assertSessionHasErrors('images');

        $this->assertDatabaseCount('product_images', 0);
    }

    /**
     * Ghi nội dung ra file tạm thật rồi bọc vào UploadedFile (test mode).
     * Không dùng UploadedFile::fake(): bản fake giữ handle mở nên trên Windows không đọc được qua đường dẫn.
     */
    private function upload(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $bytes);
        $this->tmpFiles[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }

    private function payload(Product $product, array $extra = []): array
    {
        return array_merge([
            'name' => 'Laptop thử nghiệm',
            'sku' => 'ASUS-TEST-01',
            'brand' => 'ASUS',
            'category_id' => $product->category_id,
            'short_desc' => 'Mô tả ngắn',
            'highlights' => '',
            'description' => 'Mô tả chi tiết',
            'specs' => '',
            'price' => 1000000,
            'old_price' => '',
            'stock' => 10,
            'warranty_months' => 12,
            'is_active' => '1',
            'is_featured' => '0',
        ], $extra);
    }

    private function pngBytes(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
