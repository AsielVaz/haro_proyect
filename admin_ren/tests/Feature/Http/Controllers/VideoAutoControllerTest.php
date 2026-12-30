<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Auto;
use App\Models\Imagen;
use App\Models\UsuarioHaro;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VideoAutoControllerTest extends TestCase
{
    private const SUBMIT = 'https://api-singapore.klingai.com/image-to-video/kling-4.5-preview';

    private const QUERY = 'https://api-singapore.klingai.com/tasks';

    private const RESULT = 'https://v1-kling.klingai.com/export.mp4';

    private Auto $auto;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'services.kling.key' => 'test-only', 'services.kling.media_origin' => null]);
        Http::preventStrayRequests();
        Storage::fake('local');
        Storage::fake('autos');
        Schema::create('usuario', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre');
            $table->string('permiso_banca');
        });
        Schema::create('auto', function (Blueprint $table): void {
            $table->id();
            $table->boolean('vendido')->default(false);
            $table->string('imagen')->default('/cat_autos_img/cover.png');
        });
        Schema::create('imagen', function (Blueprint $table): void {
            $table->id();
            $table->integer('id_auto');
            $table->string('url');
            $table->dateTime('fecha_subida')->nullable();
        });
        $this->auto = Auto::create(['vendido' => false]);
    }

    private function login(string $role = 'Banca'): void
    {
        $user = UsuarioHaro::create(['nombre' => 'Prueba', 'permiso_banca' => $role]);
        $this->withSession(['haro_admin.id' => $user->id]);
    }

    private function photo(string $name = 'foto.png'): int
    {
        Storage::disk('autos')->put($name, file_get_contents(public_path('images/haro-logo.png')));

        return $this->auto->imagenes()->create(['url' => '/cat_autos_img/'.$name])->id;
    }

    private function start(array $shots): TestResponse
    {
        return $this->postJson(route('autos.video.store', $this->auto), ['tomas' => $shots]);
    }

    private function poll(): TestResponse
    {
        $this->travel(12)->seconds();

        return $this->postJson(route('autos.video.refresh', $this->auto));
    }

    private function completed(string $url = self::RESULT): array
    {
        return ['code' => 0, 'data' => [['id' => '987', 'status' => 'succeeded', 'outputs' => [['type' => 'video', 'url' => $url]]]]];
    }

    private function mp4(): string
    {
        return pack('N', 24).'ftypisom'.pack('N', 512).'isommp42'.pack('N', 12).'mdatDATA'.pack('N', 8).'moov';
    }

    public function test_only_panel_users_can_generate_and_check_videos(): void
    {
        Http::fake();
        $this->start([1])->assertRedirectToRoute('login');
        $this->login('Visitante');
        $this->poll()->assertRedirectToRoute('login');
        Http::assertNothingSent();
    }

    public static function invalidShots(): array
    {
        return ['empty' => [[]], 'seven' => [range(1, 7)], 'duplicated' => [[1, 1]], 'unknown' => [[44]], 'invalid' => [['a']], 'negative' => [[-2]]];
    }

    #[DataProvider('invalidShots')]
    public function test_invalid_selection_returns_422_without_a_charge(array $shots): void
    {
        $this->login();
        Http::fake();
        $this->photo();
        $this->start($shots)->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_foreign_photos_videos_missing_files_and_sold_cars_return_422(): void
    {
        $this->login();
        Http::fake();
        $id = $this->photo();
        $foreign = Imagen::create(['id_auto' => 234, 'url' => '/cat_autos_img/foto.png']);
        $this->start([$foreign->id])->assertUnprocessable();
        foreach (['/cat_autos_img/video.mp4', '/cat_autos_img/../foto.png', '/cat_autos_img/missing.jpg', 'https://example.org/foto.png'] as $url) {
            $this->start([$this->auto->imagenes()->create(['url' => $url])->id])->assertUnprocessable();
        }
        $this->auto->update(['vendido' => true]);
        $this->start([$id])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_missing_key_returns_422_before_submitting(): void
    {
        $this->login();
        config(['services.kling.key' => '']);
        Http::fake();
        $this->start([$this->photo()])->assertUnprocessable()->assertJsonValidationErrors('tomas');
        Http::assertNothingSent();
    }

    public function test_six_ordered_shots_create_one_draft_and_store_it_once_on_the_correct_car(): void
    {
        $this->login();
        config(['services.kling.media_origin' => 'https://example.org/']);
        $ids = [];
        foreach (range(1, 6) as $i) {
            $ids[] = $this->photo("foto{$i}.png");
        }
        Http::fake([
            self::SUBMIT => Http::response(['code' => 0, 'data' => ['id' => '987', 'status' => 'submitted']]),
            self::QUERY.'?task_ids=987' => Http::sequence()->push(['code' => 0, 'data' => [['id' => '987', 'status' => 'processing']]])->push($this->completed()),
            self::RESULT => Http::response($this->mp4()),
        ]);

        $this->start(array_reverse($ids))->assertOk()->assertJsonPath('estado', 'procesando');
        $this->start($ids)->assertOk()->assertJsonPath('estado', 'procesando');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::SUBMIT
            && $request->hasHeader('Authorization', 'Bearer test-only')
            && $request['settings'] === ['resolution' => '480p', 'duration' => 10, 'aspect_ratio' => '16:9']
            && count($request['contents']) === 7
            && str_contains($request['contents'][0]['text'], '@image_6')
            && $request['contents'][1] === ['type' => 'refer_image', 'id' => 'image_1', 'url' => 'https://example.org/cat_autos_img/foto6.png']
            && $request['contents'][6]['url'] === 'https://example.org/cat_autos_img/foto1.png');

        $this->poll()->assertJsonPath('estado', 'procesando');
        $video = $this->poll()->assertOk()->assertJsonPath('estado', 'listo')->json('video');
        $this->poll()->assertJsonPath('video.id', $video['id']);
        Http::assertSentCount(4);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::RESULT && ! $request->hasHeader('Authorization'));
        $this->assertDatabaseCount('imagen', 7);
        $this->assertDatabaseHas('imagen', ['id' => $video['id'], 'id_auto' => $this->auto->id, 'url' => $video['url']]);
        $this->assertSame('/cat_autos_img/cover.png', $this->auto->fresh()->imagen);
        $this->assertSame($this->mp4(), Storage::disk('autos')->get(basename($video['url'])));
        $this->assertEmpty(Storage::disk('local')->files('kling'));
    }

    public function test_scheduler_recovers_a_lost_response_by_reference_without_resubmitting(): void
    {
        $this->login();
        $id = $this->photo();
        Http::fake([
            self::SUBMIT => Http::response('', 504),
            self::QUERY.'*' => function (Request $request) {
                $result = $this->completed();
                $result['data'][0]['external_id'] = $request['external_task_ids'];

                return Http::response($result);
            },
            self::RESULT => Http::response($this->mp4()),
        ]);
        $this->start([$id])->assertJsonPath('estado', 'procesando');
        Http::assertSent(fn (Request $request): bool => $request['contents'][1]['url'] === base64_encode(Storage::disk('autos')->get('foto.png')));
        $this->travel(1)->minute();
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertDatabaseCount('imagen', 2);
        Http::assertSentCount(3);
        $this->poll()->assertJsonPath('estado', 'listo');
    }

    public function test_rejection_and_generation_failure_allow_a_new_attempt(): void
    {
        $this->login();
        $id = $this->photo();
        Http::fake([
            self::SUBMIT => Http::sequence()->push([], 403)->push(['code' => 0, 'data' => ['id' => '987']]),
            self::QUERY.'*' => Http::response(['code' => 0, 'data' => [['id' => '987', 'status' => 'failed']]]),
        ]);
        $this->start([$id])->assertJsonPath('estado', 'error');
        $this->start([$id])->assertJsonPath('estado', 'procesando');
        $this->poll()->assertJsonPath('estado', 'error');
        $this->assertDatabaseCount('imagen', 1);
        $this->assertEmpty(Storage::disk('local')->files('kling'));
    }

    public function test_invalid_download_and_unrelated_task_are_not_saved_and_retry_never_resubmits(): void
    {
        $this->login();
        $id = $this->photo();
        Http::fake([
            self::SUBMIT => Http::response(['code' => 0, 'data' => ['id' => '987']]),
            self::QUERY.'*' => Http::sequence()->push(['code' => 0, 'data' => [['id' => 'other', 'status' => 'failed']]])
                ->push($this->completed('https://localhost/private'))->push($this->completed())->push($this->completed()),
            self::RESULT => Http::sequence()->push('<html>expired</html>')->push($this->mp4()),
        ]);
        $this->start([$id])->assertJsonPath('estado', 'procesando');
        foreach (range(1, 3) as $attempt) {
            $this->travel(2)->minutes();
            $this->poll()->assertJsonPath('estado', 'procesando');
            $this->assertDatabaseCount('imagen', 1);
        }
        $this->travel(2)->minutes();
        $this->poll()->assertJsonPath('estado', 'listo');
        $this->assertDatabaseCount('imagen', 2);
        Http::assertSentCount(7);
    }
}
