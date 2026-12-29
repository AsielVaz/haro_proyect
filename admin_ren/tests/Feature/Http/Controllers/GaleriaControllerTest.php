<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Auto;
use App\Models\Imagen;
use App\Models\UsuarioHaro;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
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
