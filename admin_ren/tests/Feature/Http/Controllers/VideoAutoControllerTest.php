<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Auto;
use App\Models\Imagen;
use App\Models\UsuarioHaro;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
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
            'services.kling.driver' => 'api', 'services.kling.key' => 'test-only', 'services.kling.media_origin' => null,
            'services.kling.worker_token' => null, 'services.kling.worker_url' => null]);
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

    private function localPanel(): void
    {
        $this->login();
        config(['services.kling.driver' => 'cli', 'services.kling.key' => null, 'services.kling.cli_users' => ['1']]);
        Process::preventStrayProcesses();
    }

    private function desktopOrder(): array
    {
        $this->localPanel();
        config(['services.kling.driver' => 'desktop', 'services.kling.key' => 'never-use-the-api']);
        $start = $this->start([$this->photo()])->assertOk()->assertJsonPath('cancel', true)->json();
        $this->assertStringStartsWith('harokling://video/web/1/'.$start['reference'].'/', $start['open']);

        return [['auto' => $this->auto->id, 'reference' => $start['reference']], basename($start['open'])];
    }

    public function test_desktop_redeems_only_once_and_does_not_submit_another_video_after_reopening(): void
    {
        Process::fake();
        [$key, $ticket] = $this->desktopOrder();
        $endpoint = 'https://localhost/api/kling/equipo';
        $control = route('autos.video.desktop', $this->auto);
        $claim = $key + ['action' => 'claim', 'clip' => 'trim-1s'];
        $reserve = $key + ['action' => 'reserve'];

        $this->withToken($ticket)->postJson('http://localhost/api/kling/equipo', $claim)->assertNotFound();
        $this->withToken(str_repeat('0', 64))->postJson($endpoint, $claim)->assertForbidden();
        $this->withToken($ticket)->postJson($endpoint, $key + ['action' => 'claim'])->assertJsonPath('ok', false);
        $this->assertStringContainsString('Actualiza Haro Kling', $this->poll()->json('mensaje'));
        $job = $this->withToken($ticket)->postJson($endpoint, $claim)->assertOk()
            ->assertJsonPath('clip', 'trim-1s')
            ->assertJsonPath('image', base64_encode(Storage::disk('autos')->get('foto.png')))->assertJsonMissingPath('file')->json();
        $this->postJson($endpoint, $claim)->assertForbidden();
        $this->postJson($endpoint, $reserve)->assertForbidden();
        $this->withToken($job['session'])->postJson($endpoint, $reserve)->assertJsonPath('ok', true);
        $this->postJson($endpoint, $reserve)->assertJsonPath('ok', false);
        $this->postJson($control, $key + ['action' => 'cancel'])->assertConflict();
        $this->postJson($endpoint, $key + ['action' => 'report', 'status' => 'submitted', 'task_id' => 'cli-8'])->assertJsonPath('ok', true);
        $this->poll()->assertJsonPath('reopen', false)->assertJsonPath('cancel', false)->assertJsonMissingPath('open');
        $this->travel(3)->minutes();
        $again = $this->postJson($control, $key + ['action' => 'open'])->assertOk()->json('open');
        $newSession = $this->withToken(basename($again))->postJson($endpoint, $claim)
            ->assertJsonPath('task_id', 'cli-8')->assertJsonMissingPath('prompt')->assertJsonMissingPath('image')->json('session');
        $report = $key + ['action' => 'report', 'status' => 'succeeded', 'task_id' => 'cli-8'];
        $this->withToken($newSession)->postJson($endpoint, $report + ['url' => self::RESULT])->assertJsonValidationErrors('video');
        $this->postJson($endpoint, $report + ['video' => UploadedFile::fake()->createWithContent('video.mp4', 'invalido')])
            ->assertJsonValidationErrors('video');
        $upload = fn (): array => $report + ['video' => UploadedFile::fake()->createWithContent('video.mp4', $this->mp4())->mimeType('video/mp4')];
        $this->withToken($job['session'])->post($endpoint, $upload())->assertForbidden();
        $this->withToken($newSession)->post($endpoint, $upload())->assertJsonPath('estado', 'listo');
        $this->post($endpoint, $upload())->assertJsonPath('ok', false);
        $this->poll()->assertJsonPath('estado', 'listo');
        $this->assertSame($this->mp4(), Storage::disk('autos')->get('kling_'.$key['reference'].'.mp4'));
        $this->assertDatabaseCount('imagen', 2);
        $id = $this->poll()->json('video.id');
        $this->deleteJson(route('autos.media.destroy', [$this->auto, $id]))->assertOk();
        $this->poll()->assertJsonPath('estado', 'inactivo')->assertJsonMissingPath('video');
        Storage::disk('autos')->assertMissing('kling_'.$key['reference'].'.mp4');
        Process::assertNothingRan();
        Http::assertNothingSent();
    }

    public function test_expired_desktop_link_is_rejected_with_410_and_only_the_owner_can_reopen_or_cancel(): void
    {
        [$key, $ticket] = $this->desktopOrder();
        $endpoint = 'https://localhost/api/kling/equipo';
        $control = route('autos.video.desktop', $this->auto);
        $this->travel(6)->minutes();
        $this->withToken($ticket)->postJson($endpoint, $key + ['action' => 'claim'])->assertGone();
        $this->login();
        config(['services.kling.cli_users' => ['1', '2']]);
        $this->postJson($control, $key + ['action' => 'open'])->assertForbidden();
        $this->postJson($control, $key + ['action' => 'cancel'])->assertForbidden();
        $this->poll()->assertJsonMissingPath('reference');
        $this->withSession(['haro_admin.id' => 1]);
        $this->postJson($control, $key + ['action' => 'cancel'])->assertJsonPath('estado', 'inactivo');
        $this->postJson($endpoint, $key + ['action' => 'claim'])->assertJsonPath('ok', false);
        $this->assertEmpty(Storage::disk('local')->files('kling'));
        Http::assertNothingSent();
    }

    public function test_desktop_can_cancel_before_charging_and_panel_users_can_download_the_connector(): void
    {
        $this->get(route('kling.download'))->assertRedirectToRoute('login');
        $this->get(route('kling.installer', 'windows'))->assertRedirectToRoute('login');
        $this->get(route('kling.installer', 'mac'))->assertRedirectToRoute('login');
        [$key, $ticket] = $this->desktopOrder();
        $this->get(route('kling.download'))->assertDownload('haro-kling.cjs');
        $this->get(route('kling.installer', 'windows'))->assertDownload('HaroKling-Setup.exe');
        $this->get(route('kling.installer', 'mac'))->assertDownload('HaroKling-macOS.zip');
        $this->get('/kling/instalador/otro')->assertNotFound();
        $endpoint = 'https://localhost/api/kling/equipo';
        $session = $this->withToken($ticket)->postJson($endpoint, $key + ['action' => 'claim', 'clip' => 'trim-1s'])->json('session');
        $this->withToken($session)->postJson($endpoint, $key + ['action' => 'cancel'])->assertJsonPath('ok', true);
        $this->poll()->assertJsonPath('estado', 'inactivo');
        $this->assertDatabaseCount('imagen', 1);
        Http::assertNothingSent();
    }

    public function test_cli_denies_a_panel_user_without_credit_permission_with_403(): void
    {
        $this->localPanel();
        config(['services.kling.cli_users' => ['12']]);
        Process::fake();

        $this->start([$this->photo()])->assertForbidden();
        Process::assertNothingRan();
        $this->assertEmpty(Storage::disk('local')->files('kling'));
    }

    public function test_development_server_serves_only_local_gallery_files_to_panel_users(): void
    {
        $this->photo();
        $this->get('/cat_autos_img/foto.png')->assertRedirectToRoute('login');
        $this->login();
        $this->get('/cat_autos_img/foto.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        Storage::disk('autos')->put('clip.mp4', $this->mp4());
        $this->get('/cat_autos_img/clip.mp4')->assertOk()->assertHeader('Content-Type', 'video/mp4');
        Storage::disk('autos')->put('private.json', '{}');
        $this->get('/cat_autos_img/private.json')->assertNotFound();
        $this->get('/cat_autos_img/missing.png')->assertNotFound();
    }

    public function test_remote_queue_requires_https_and_a_configured_secret_before_releasing_photos(): void
    {
        $this->localPanel();
        $this->start([$this->photo()]);
        $path = 'https://localhost/api/kling/worker';
        $next = ['action' => 'next'];
        $secret = str_repeat('x', 64);

        $this->postJson($path, $next)->assertNotFound();
        config(['services.kling.worker_token' => $secret]);
        $this->postJson($path, $next)->assertForbidden();
        $this->withToken('wrong')->postJson($path, $next)->assertForbidden();
        $this->withToken($secret)->postJson('http://localhost/api/kling/worker', $next)->assertNotFound();
        $this->postJson($path, $next)->assertOk()->assertJsonMissingPath('file')
            ->assertJsonPath('image', base64_encode(Storage::disk('autos')->get('foto.png')));
    }

    public function test_remote_reservation_is_unique_and_a_mismatched_video_is_never_saved(): void
    {
        $this->localPanel();
        $secret = str_repeat('x', 64);
        config(['services.kling.worker_token' => $secret]);
        $this->start([$this->photo()]);
        $path = 'https://localhost/api/kling/worker';
        $this->withToken($secret);
        Http::fake([self::RESULT => Http::response($this->mp4())]);
        $job = $this->postJson($path, ['action' => 'next'])->assertOk()->json();
        $key = ['auto' => $this->auto->id, 'reference' => $job['reference']];

        $this->postJson($path, ['action' => 'next'])->assertExactJson([]);
        $this->postJson($path, $key + ['action' => 'reserve'])->assertJsonPath('ok', true);
        $this->postJson($path, $key + ['action' => 'reserve'])->assertJsonPath('ok', false);
        $this->postJson($path, $key + ['action' => 'report', 'task_id' => 'job', 'status' => 'submitted'])->assertJsonPath('ok', true);
        $this->travel(12)->seconds();
        $this->postJson($path, ['action' => 'next'])->assertJsonPath('task_id', 'job')->assertJsonMissingPath('image');
        $complete = $key + ['action' => 'report', 'status' => 'succeeded', 'url' => self::RESULT];
        $this->postJson($path, $complete + ['task_id' => 'stranger'])->assertJsonPath('ok', false);
        Http::assertNothingSent();
        $this->postJson($path, $complete + ['task_id' => 'job'])->assertJsonPath('ok', true);
        $this->postJson($path, $complete + ['task_id' => 'job'])->assertJsonPath('ok', false);
        $this->assertDatabaseCount('imagen', 2);
        Http::assertSentCount(1);
        $this->poll()->assertJsonPath('estado', 'listo');
    }

    public function test_remote_worker_submits_the_received_photo_and_reports_the_id_without_leaving_a_copy(): void
    {
        $this->localPanel();
        $secret = str_repeat('y', 64);
        $url = 'https://haro.example/admin_ren';
        config(['services.kling.worker_token' => $secret, 'services.kling.worker_url' => $url]);
        $reference = '6e08b8ba-0b4b-4a75-9b8c-e76df17f3ee2';
        $image = file_get_contents(public_path('images/haro-logo.png'));
        Http::fake([$url.'/api/kling/worker' => Http::sequence()
            ->push(['auto' => 9, 'reference' => $reference, 'task_id' => null, 'image' => base64_encode($image),
                'prompt' => 'A car commercial', 'type' => 'png', 'file' => '.env'])
            ->push(['ok' => true])->push(['ok' => true])]);
        $actual = null;
        Process::fake(function (PendingProcess $process) use (&$actual): string {
            $actual = file_get_contents($process->command[array_search('--image', $process->command, true) + 1]);

            return '{"ok":true,"body":{"generationId":"cli-task"}}';
        });

        $this->artisan('autos:kling')->assertSuccessful();
        $this->assertSame($image, $actual);
        $this->assertEmpty(Storage::disk('local')->files('kling'));
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.$secret)
            && $request['action'] === 'report' && $request['status'] === 'submitted' && $request['task_id'] === 'cli-task'
            && $request['reference'] === $reference && $request['auto'] === 9);
        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('image_to_video', $process->command, true), 1);
    }

    public function test_only_the_local_worker_sends_the_request_and_saves_one_mp4_without_an_api_key(): void
    {
        $this->localPanel();
        $id = $this->photo();
        Http::fake([self::RESULT => Http::response($this->mp4())]);
        Process::fake([
            '*image_to_video*' => '{"ok":true,"body":{"generationId":"job-123","status":"submitted"}}',
            '*query_tasks*' => Process::sequence([
                '{"ok":true,"body":{"generationId":"other","status":"failed"}}',
                '{"ok":true,"body":{"generationId":"job-123","status":"processing"}}',
                json_encode(['ok' => true, 'body' => ['generationId' => 'job-123', 'status' => 'succeed', 'works' => [['url' => self::RESULT]]]]),
            ]),
        ]);

        $this->start([$id])->assertJsonPath('estado', 'procesando');
        $this->start([$id])->assertJsonPath('estado', 'procesando');
        $this->poll()->assertJsonPath('estado', 'procesando');
        $this->artisan('schedule:run')->assertSuccessful();
        Process::assertNothingRan();
        Http::assertNothingSent();
        $this->artisan('autos:kling')->assertSuccessful();
        Process::assertRan(fn (PendingProcess $process): bool => array_slice($process->command, -16, 13) === [
            'image_to_video', '--model', 'kling-video-v4_5_preview', '--image', Storage::disk('autos')->path('foto.png'),
            '--duration', '10', '--resolution', '480p', '--aspect_ratio', '16:9', '--imageCount', '1',
        ]);
        foreach (range(1, 3) as $i) {
            $this->travel(35)->seconds();
            $this->artisan('autos:kling')->assertSuccessful();
        }
        $video = $this->poll()->assertJsonPath('estado', 'listo')->json('video');
        $this->artisan('autos:kling')->assertSuccessful();
        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('image_to_video', $process->command, true), 1);
        Process::assertRanTimes(fn (PendingProcess $process): bool => array_slice($process->command, -3) === ['query_tasks', 'job-123', '--quiet'], 3);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('imagen', ['id_auto' => $this->auto->id, 'url' => $video['url']]);
        $this->assertSame($this->mp4(), Storage::disk('autos')->get(basename($video['url'])));
        $this->assertEmpty(Storage::disk('local')->files('kling'));
    }

    #[RequiresPhpExtension('gd')]
    public function test_cli_prepares_six_photos_in_selected_order_and_removes_the_private_reference(): void
    {
        $this->localPanel();
        $ids = [];
        foreach (range(1, 6) as $number) {
            $name = "shot{$number}.png";
            $ids[] = $this->photo($name);
            $image = imagecreatetruecolor(400, 300);
            imagefill($image, 0, 0, imagecolorallocate($image, $number * 35, 0, 0));
            imagepng($image, Storage::disk('autos')->path($name));
        }
        $panels = [];
        Process::fake(function (PendingProcess $process) use (&$panels): string {
            $path = $process->command[array_search('--image', $process->command, true) + 1];
            $sheet = imagecreatefromjpeg($path);
            foreach ([405, 1215] as $y) {
                foreach ([480, 1440, 2400] as $x) {
                    $panels[] = (int) round((imagecolorat($sheet, $x, $y) >> 16) / 35);
                }
            }

            return '{"ok":true,"body":{"generationId":"job-2"}}';
        });

        $this->start(array_reverse($ids))->assertJsonPath('estado', 'procesando');
        $this->artisan('autos:kling')->assertSuccessful();
        $this->assertSame([6, 5, 4, 3, 2, 1], $panels);
        Process::assertRan(fn (PendingProcess $process): bool => str_contains(implode(' ', $process->command), 'Shot 6, 8.3-10.0s: use row 2, panel 3 of 3'));
        $this->assertSame(['kling/1.json'], Storage::disk('local')->files('kling'));
        Http::assertNothingSent();
    }

    public function test_worker_skips_a_car_sold_after_queueing(): void
    {
        $this->localPanel();
        Process::fake();
        $this->start([$this->photo()])->assertJsonPath('estado', 'procesando');
        $this->auto->update(['vendido' => true]);

        $this->artisan('autos:kling')->assertSuccessful();
        $this->poll()->assertJsonPath('estado', 'error');
        Process::assertNothingRan();
        $this->assertEmpty(Storage::disk('local')->files('kling'));
    }

    public function test_cli_rejection_frees_the_queue_without_falling_back_to_the_api(): void
    {
        $this->localPanel();
        config(['services.kling.key' => 'unused']);
        Process::fake(['*image_to_video*' => Process::result('{"ok":false,"status":402,"body":"No credits"}', exitCode: 1)]);
        $this->start([$this->photo()]);

        $this->artisan('autos:kling')->assertSuccessful();
        $this->poll()->assertJsonPath('estado', 'error');
        $this->assertEmpty(Storage::disk('local')->files('kling'));
        Http::assertNothingSent();
        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('image_to_video', $process->command, true), 1);
    }

    public function test_uncertain_cli_submission_recovers_the_receipt_without_sending_again(): void
    {
        $this->localPanel();
        $id = $this->photo();
        Process::fake([
            '*image_to_video*' => Process::result('{"ok":false,"status":400}', exitCode: 3),
            '*query_tasks*' => '{"ok":true,"body":{"generationId":"recovered","status":"failed"}}',
        ]);
        $this->start([$id]);
        $this->artisan('autos:kling')->assertSuccessful();
        $this->artisan('autos:kling')->assertSuccessful();
        $this->start([$id])->assertJsonPath('estado', 'procesando');
        $reference = Storage::disk('local')->json('kling/1.json')['reference'];
        Storage::disk('local')->put("kling/{$reference}.receipt", '{"generationId":"recovered"}');
        $this->travel(1)->minute();

        $this->artisan('autos:kling')->assertSuccessful();
        $this->poll()->assertJsonPath('estado', 'error');
        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('image_to_video', $process->command, true), 1);
        Process::assertRan(fn (PendingProcess $process): bool => in_array('recovered', $process->command, true));
        $this->assertEmpty(Storage::disk('local')->files('kling'));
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
