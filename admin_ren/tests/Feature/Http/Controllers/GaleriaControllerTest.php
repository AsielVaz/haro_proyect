<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Auto;
use App\Models\Imagen;
use App\Models\UsuarioHaro;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GaleriaControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

        Schema::create('usuario', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre');
            $table->string('permiso_banca');
        });
        Schema::create('auto', function (Blueprint $table): void {
            $table->id();
            $table->boolean('vendido')->default(false);
            $table->string('imagen');
        });
        Schema::create('imagen', function (Blueprint $table): void {
            $table->id();
            $table->integer('id_auto');
            $table->string('url');
            $table->dateTime('fecha_subida')->nullable();
        });
    }

    private function login(string $permission = 'Banca'): void
    {
        $user = UsuarioHaro::create(['nombre' => 'Editor', 'permiso_banca' => $permission]);
        $this->withSession(['haro_admin.id' => $user->id]);
    }

    public function test_guests_cannot_upload_files(): void
    {
        $this->post(route('galeria.store'))->assertRedirectToRoute('login');
    }

    public function test_removing_the_cover_uses_the_next_photo_and_never_a_video(): void
    {
        $this->login();
        $disk = Storage::fake('autos');
        $auto = Auto::create(['imagen' => '/cat_autos_img/uno.jpg']);
        $files = [];
        foreach (['uno.jpg', 'kling_42.mp4', 'dos.webp'] as $name) {
            $disk->put($name, 'archivo');
            $files[] = Imagen::create(['id_auto' => $auto->id, 'url' => '/cat_autos_img/'.$name]);
        }
        [$cover, $video, $photo] = $files;
        $this->deleteJson(route('autos.media.destroy', [$auto, $cover]))
            ->assertOk()->assertJsonPath('deleted', $cover->id)->assertJsonPath('cover', $photo->id);
        $this->assertSame($photo->url, $auto->fresh()->imagen);
        $disk->assertMissing('uno.jpg');
        $this->deleteJson(route('autos.media.destroy', [$auto, $photo]))->assertOk()->assertJsonPath('cover', null);
        $this->assertSame('', $auto->fresh()->imagen);
        $disk->assertMissing('dos.webp');
        $disk->assertExists('kling_42.mp4');
        $this->deleteJson(route('autos.media.destroy', [$auto, $video]))->assertOk();
        $this->assertDatabaseCount('imagen', 0);
        $disk->assertMissing('kling_42.mp4');
        $this->deleteJson(route('autos.media.destroy', [$auto, $video]))->assertNotFound();
    }

    public function test_deletion_requires_access_and_an_exact_vehicle_match(): void
    {
        $disk = Storage::fake('autos');
        $disk->put('auto.webm', 'video');
        $auto = Auto::create(['imagen' => '/cat_autos_img/portada.jpg']);
        $other = Auto::create(['imagen' => '']);
        $video = Imagen::create(['id_auto' => $auto->id, 'url' => '/cat_autos_img/auto.webm']);
        $url = route('autos.media.destroy', [$auto, $video]);
        $this->deleteJson($url)->assertRedirectToRoute('login');
        $this->login('Visitante');
        $this->deleteJson($url)->assertRedirectToRoute('login');
        $this->login();
        $this->deleteJson(route('autos.media.destroy', [$other, $video]))->assertNotFound();
        $this->delete(route('galeria.destroy', $video))->assertStatus(422);
        $disk->assertExists('auto.webm');
        $this->assertDatabaseHas('imagen', ['id' => $video->id, 'id_auto' => $auto->id]);
        $this->deleteJson($url)->assertOk();
        $this->assertSame('/cat_autos_img/portada.jpg', $auto->fresh()->imagen);
        $disk->assertMissing('auto.webm');
    }

    public function test_shared_files_are_kept_until_the_last_reference_is_removed(): void
    {
        $this->login();
        $disk = Storage::fake('autos');
        $disk->put('foto.png', 'foto');
        $url = '/cat_autos_img/foto.png';
        $auto = Auto::create(['imagen' => $url]);
        $cover = Imagen::create(['id_auto' => $auto->id, 'url' => $url]);
        $copy = Imagen::create(['id_auto' => 0, 'url' => $url]);
        $this->deleteJson(route('autos.media.destroy', [$auto, $cover]))->assertOk();
        $disk->assertExists('foto.png');
        $this->delete(route('galeria.destroy', $copy))->assertSessionHas('success');
        $disk->assertMissing('foto.png');
    }

    public function test_removal_keeps_files_on_rollback_and_ignores_paths_outside_the_gallery(): void
    {
        $this->login();
        $disk = Storage::fake('autos');
        $disk->put('foto.png', 'foto');
        $auto = Auto::create(['imagen' => '/cat_autos_img/foto.png']);
        $cover = Imagen::create(['id_auto' => $auto->id, 'url' => $auto->imagen]);
        DB::beginTransaction();
        try {
            $this->deleteJson(route('autos.media.destroy', [$auto, $cover]))->assertOk();
        } finally {
            DB::rollBack();
        }
        $this->assertSame($cover->url, $auto->fresh()->imagen);
        $this->assertDatabaseHas('imagen', ['id' => $cover->id]);
        $disk->assertExists('foto.png');
        $other = Imagen::create(['id_auto' => 0, 'url' => '/cat_autos_img/../foto.png']);
        $this->delete(route('galeria.destroy', $other))->assertSessionHas('success');
        $disk->assertExists('foto.png');
    }

    public function test_users_without_gallery_access_cannot_upload_files(): void
    {
        $this->login('Visitante');

        $this->post(route('galeria.store'))->assertRedirectToRoute('login');
    }

    public function test_gallery_accepts_photos_and_videos_together_and_uses_detected_extensions(): void
    {
        $this->login();
        $disk = Storage::fake('autos');

        $response = $this->post(route('galeria.store'), ['imagenes' => [
            UploadedFile::fake()->create('video.jpg', 102400, 'video/mp4'),
            UploadedFile::fake()->create('recorrido.webm', 19500, 'video/webm'),
            UploadedFile::fake()->create('portada.jpg', 12288, 'image/jpeg'),
        ]]);

        $response->assertSessionHasNoErrors()->assertSessionHas('success');
        $urls = Imagen::where('id_auto', 0)->orderBy('id')->pluck('url');
        $this->assertSame(['mp4', 'webm', 'jpg'], $urls->map(fn (string $url): string => pathinfo($url, PATHINFO_EXTENSION))->all());
        $disk->assertExists($urls->map(fn (string $url): string => basename($url))->all());
    }

    public static function invalidUploads(): array
    {
        return [
            'texto renombrado' => ['text/plain', 20, 'Elige fotos JPG, PNG o WebP y videos MP4 o WebM.'],
            'video grande' => ['video/mp4', 102401, 'El video supera el límite de 100 MB.'],
            'foto grande' => ['image/png', 12289, 'La foto supera el límite de 12 MB.'],
        ];
    }

    #[DataProvider('invalidUploads')]
    public function test_an_invalid_file_rejects_the_entire_batch(string $mime, int $size, string $message): void
    {
        $this->login();
        $disk = Storage::fake('autos');

        $response = $this->post(route('galeria.store'), ['imagenes' => [
            UploadedFile::fake()->create('foto.png', 10, 'image/png'),
            UploadedFile::fake()->create('archivo.mp4', $size, $mime),
        ]]);

        $response->assertSessionHasErrors(['imagenes.1' => $message]);
        $this->assertDatabaseCount('imagen', 0);
        $this->assertSame([], $disk->allFiles());
    }

    public function test_batch_assignment_uses_the_first_photo_as_cover_even_when_a_video_is_first(): void
    {
        $this->login();
        $auto = Auto::create(['imagen' => '']);
        $video = Imagen::create(['id_auto' => 0, 'url' => '/auto.MP4']);
        $photo = Imagen::create(['id_auto' => 0, 'url' => '/auto.png']);

        $response = $this->patch(route('galeria.assign-batch'), ['assignments' => [
            ['image_id' => $video->id, 'auto_id' => $auto->id],
            ['image_id' => $photo->id, 'auto_id' => $auto->id],
        ]]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('auto', ['id' => $auto->id, 'imagen' => '/auto.png']);
        $this->assertSame(2, $auto->imagenes()->count());
    }

    public function test_a_video_can_be_assigned_without_a_cover_photo(): void
    {
        $this->login();
        $auto = Auto::create(['imagen' => '']);
        $video = Imagen::create(['id_auto' => 0, 'url' => '/auto.webm']);

        $response = $this->patch(route('galeria.assign', $video), ['auto_id' => $auto->id]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('imagen', ['id' => $video->id, 'id_auto' => $auto->id]);
        $this->assertSame('', $auto->fresh()->imagen);
    }

    public function test_cover_action_rejects_a_video_and_keeps_the_current_photo(): void
    {
        $this->login();
        $auto = Auto::create(['imagen' => '/actual.jpg']);
        $video = Imagen::create(['id_auto' => $auto->id, 'url' => '/auto.webm']);

        $response = $this->patch(route('autos.cover', [$auto, $video]));

        $response->assertUnprocessable();
        $this->assertSame('/actual.jpg', $auto->fresh()->imagen);
    }
}
