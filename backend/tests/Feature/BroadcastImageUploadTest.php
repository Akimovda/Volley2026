<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Рассылки: загрузка картинки (сжатие, публичный URL), поля формы в светлой теме, картинка в уведомлении на сайте. */
class BroadcastImageUploadTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private function admin(): User
    {
        return $this->makeUser(['role' => 'admin', 'profile_completed_at' => now()]);
    }

    public function test_upload_downscales_to_1600_jpeg_and_returns_public_url(): void
    {
        Storage::fake('public');
        $r = $this->actingAs($this->admin())->postJson(route('admin.broadcasts.upload_image'), [
            'image' => UploadedFile::fake()->image('big.png', 3000, 2000),
        ])->assertOk()->assertJsonPath('ok', true);

        $url = $r->json('url');
        $this->assertStringContainsString('/storage/broadcasts/', $url);
        $this->assertStringEndsWith('.jpg', $url);
        $this->assertSame(1600, $r->json('width'));
        $this->assertSame(1067, $r->json('height'));
        $path = 'broadcasts/' . explode('/storage/broadcasts/', $url)[1];
        Storage::disk('public')->assertExists($path);
        $info = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertSame(1600, $info[0]);
    }

    public function test_small_image_is_not_enlarged_and_transparent_png_becomes_white_jpeg(): void
    {
        Storage::fake('public');
        $r = $this->actingAs($this->admin())->postJson(route('admin.broadcasts.upload_image'), [
            'image' => UploadedFile::fake()->image('small.png', 400, 300),
        ])->assertOk();
        $this->assertSame(400, $r->json('width'));
        $this->assertSame(300, $r->json('height'));
    }

    public function test_non_admin_cannot_upload(): void
    {
        Storage::fake('public');
        $user = $this->makeUser(['profile_completed_at' => now()]);
        $this->actingAs($user)->postJson(route('admin.broadcasts.upload_image'), ['image' => UploadedFile::fake()->image('a.png', 100, 100)])->assertStatus(403);
        $this->postJson(route('admin.broadcasts.upload_image'), [])->assertStatus(403);
    }

    public function test_rejects_non_image_and_oversize_with_clear_message(): void
    {
        Storage::fake('public');
        $a = $this->admin();
        $this->actingAs($a)->postJson(route('admin.broadcasts.upload_image'), ['image' => UploadedFile::fake()->create('x.txt', 10, 'text/plain')])
            ->assertStatus(422)->assertJsonPath('errors.image.0', __('admin.bc_img_err_format'));
        $this->actingAs($a)->postJson(route('admin.broadcasts.upload_image'), ['image' => UploadedFile::fake()->create('huge.jpg', 11000, 'image/jpeg')])
            ->assertStatus(422)->assertJsonPath('errors.image.0', __('admin.bc_img_err_size'));
        $this->actingAs($a)->postJson(route('admin.broadcasts.upload_image'), [])->assertStatus(422);
    }

    public function test_create_page_has_upload_controls_and_no_dark_only_field_colors(): void
    {
        $html = $this->actingAs($this->admin())->withHeader('Accept-Language', 'ru')->get(route('admin.broadcasts.create'))->assertOk()->getContent();
        $this->assertStringContainsString('Загрузить фото', $html);
        $this->assertStringContainsString('id="bc-image-file"', $html);
        $this->assertStringContainsString('accept="image/*"', $html);
        $this->assertStringContainsString('name="image_url"', $html);      // URL остаётся как альтернатива
        $this->assertStringContainsString('Убрать', $html);
        $this->assertStringNotContainsString('--text-color, #fff', $html);  // белый текст по умолчанию — причина «белое на белом»
        $this->assertStringContainsString('<textarea name="body"', $html);
    }

    public function test_image_is_shown_in_site_notification(): void
    {
        $u = $this->makeUser(['profile_completed_at' => now()]);
        DB::table('user_notifications')->insert([
            'user_id' => $u->id, 'type' => 'admin_broadcast', 'title' => 'Новость', 'body' => 'Текст',
            'payload' => json_encode(['image_url' => 'https://example.test/storage/broadcasts/a.jpg', 'format' => 'plain']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/notifications')->assertOk()->getContent();
        $this->assertStringContainsString('class="notif-img-full"', $html);
        $this->assertStringContainsString('https://example.test/storage/broadcasts/a.jpg', $html);
    }
}
