
const test = require('node:test');
const assert = require('node:assert/strict');
const { mkdtempSync, writeFileSync, readFileSync, rmSync, readdirSync, rmdirSync, existsSync } = require('node:fs');
const { join } = require('node:path');
const { spawnSync, execFileSync } = require('node:child_process');
const { tmpdir } = require('node:os');
const { parseLink, processVideo, apiFor, trimVideo, prepareVideo } = require('../resources/js/haro-kling.cjs');

const url = 'harokling://video/web/4178/38c3a507-8855-41a5-97cf-c5ffd9711d21/' + 'a'.repeat(64);
const link = parseLink(url);
const valid = {
    ok:true,
    body:{availableModels:{image_to_video:{models:[{
        model:'kling-video-v4_5_preview',
        arguments:[{name:'duration',allowedValues:['10']}, {name:'resolution',allowedValues:['480p']},
            {name:'aspect_ratio',allowedValues:['16:9']}],
    }]}}},
};
const job = {type:'jpg', image:'/9j/AA==', prompt:'Stationary car', multiple:true};
const video = 'https://v1-kling.klingai.com/auto.mp4';
const edited = Buffer.from('trimmed video');

function bridge(t) {
    const folder = mkdtempSync(join(tmpdir(), 'haro-test-'));
    t.after(() => rmdirSync(folder));
    return {folder, wait:async () => {}, prepare:async () => edited};
}

test('the desktop sends the edited MP4 to Haro using the redeemed session', async () => {
    const session = 'b'.repeat(64);
    const api = apiFor(link, async (endpoint, {headers, body}) => {
        assert.equal(endpoint, link.endpoint);
        if (typeof body === 'string') {
            assert.equal(JSON.parse(body).clip, 'trim-1s');
            return Response.json({ok:true, auto:link.auto, reference:link.reference, session, clip:'trim-1s'});
        }
        assert.equal(headers.Authorization, 'Bearer ' + session);
        assert.equal(headers['Content-Type'], undefined);
        assert.equal(body.get('task_id'), 'job-1');
        assert.equal(body.get('reference'), link.reference);
        assert.equal(body.has('url'), false);
        assert.equal(body.get('video').type, 'video/mp4');
        assert.deepEqual(Buffer.from(await body.get('video').arrayBuffer()), edited);
        return Response.json({ok:true, estado:'listo'});
    });
    await api('claim');
    assert.equal((await api('report', {status:'succeeded', task_id:'job-1'}, edited)).estado, 'listo');
});

test('the editor rejects non-Kling hosts and invalid video input', async () => {
    await assert.rejects(prepareVideo('https://klingai.com.example.org/file.mp4'), /enlace/);
    assert.throws(() => trimVideo(Buffer.from('not a movie')), /MP4/);
});

test('a server without clip upload support is detected before credit confirmation', async () => {
    const api = apiFor(link, async () => Response.json({ok:true, auto:link.auto,
        reference:link.reference, session:'c'.repeat(64), ...job}));
    await assert.rejects(processVideo(link, async () => assert.fail('Unexpected confirmation'),
        {api, run:() => assert.fail('Unexpected CLI invocation')}), /Actualiza el servidor/);
});

test('a failed cut never uploads the original or loses the receipt', async t => {
    const settings = bridge(t);
    const receipt = join(settings.folder, link.reference + '.receipt');
    writeFileSync(receipt, JSON.stringify({generationId:'finished-clip'}));
    try {
        await assert.rejects(processVideo(link, async () => assert.fail('Unexpected credit confirmation'), {
            ...settings,
            api:async action => {
                assert.equal(action, 'claim');
                return {task_id:'finished-clip'};
            },
            run:args => {
                if (args[0] === 'who_am_i') return valid;
                assert.deepEqual(args, ['query_tasks','finished-clip']);
                return {ok:true,body:{status:'completed',works:[{url:video}]}};
            },
            prepare:async () => {throw new Error('Recorte incompleto');},
        }), /Recorte incompleto/);
        assert.equal(JSON.parse(readFileSync(receipt)).generationId, 'finished-clip');
    } finally {
        rmSync(receipt, {force:true});
    }
});

for (const audio of [true, false]) {
    test('cuts the red intro at exactly 1 s, 24 fps, audio=' + audio, {skip:!process.env.HARO_TEST_FFMPEG}, t => {
        const editor = process.env.HARO_TEST_FFMPEG;
        const dir = mkdtempSync(join(tmpdir(), 'haro-cut-test-'));
        const src = join(dir, 'input.mp4');
        const dest = join(dir, 'output.mp4');
        t.after(() => {
            for (const file of [src, dest]) rmSync(file, {force:true});
            rmdirSync(dir);
        });
        const ff = args => execFileSync(editor, ['-nostdin', '-loglevel', 'error', ...args],
            {windowsHide:true, timeout:30000, maxBuffer:2000000});
        ff(['-f','lavfi','-i','color=c=red:s=854x480:r=24:d=1[a];color=c=blue:s=854x480:r=24:d=9[b];[a][b]concat=n=2:v=1:a=0',
            ...(audio ? ['-f','lavfi','-i','anoisesrc=d=9:r=48000,adelay=1000:all=1','-c:a','aac'] : []),
            '-c:v','libx264','-preset','ultrafast','-g','240','-sc_threshold','0',src]);
        writeFileSync(dest, trimVideo(readFileSync(src), editor));
        const rgb = ff(['-i',dest,'-vf','scale=2:2','-pix_fmt','rgb24','-f','rawvideo','pipe:1']);
        assert.equal(rgb.length, 9 * 24 * 2 * 2 * 3);
        assert.ok(rgb[0] < 10 && rgb[2] > 240, 'only blue frames should remain');
        if (audio) {
            const pcm = ff(['-i',dest,'-map','0:a:0','-ac','1','-ar','48000','-f','s16le','pipe:1']);
            assert.ok(Math.abs(pcm.length / 2 - 9 * 48000) < 1024, 'sample count ' + pcm.length / 2);
            assert.ok(pcm.subarray(4800,9600).some(sample => sample > 16), 'audio begins without the initial silence');
        }
    });
}

test('only supported Haro hosts and well-formed links are accepted', () => {
    assert.equal(link.auto, 4178);
    assert.equal(link.endpoint, 'https://seminuevosharo.mx/admin_ren/api/kling/equipo');
    for (const invalid of [url + '?next=evil', url.replace('web', 'other'), url.replace('/4178/', '/../'), url.slice(0, -1)]) {
        assert.throws(() => parseLink(invalid));
    }
});

test('desktop reports an invalid link as one JSON event without exposing the link', () => {
    const result = spawnSync(process.execPath, [require.resolve('../resources/js/haro-kling.cjs'), 'escritorio'], {
        input:url + '?invalid\n', encoding:'utf8', windowsHide:true, timeout:5000,
    });
    assert.equal(result.status, 1);
    assert.equal(result.stderr, '');
    assert.equal(JSON.parse(result.stdout).kind, 'error');
    assert.equal(result.stdout.includes(link.ticket), false);
});

test('cancel before login never runs the CLI', async t => {
    const calls = [];
    const result = await processVideo(link, async (_, title, detail, button) => {
        assert.match(title, /4178/);
        assert.match(detail, /créditos/);
        assert.equal(button, 'Generar video');
        return false;
    }, {
        ...bridge(t), api:async action => {calls.push(action); return job;},
        run:() => assert.fail('Unexpected CLI invocation'),
    });
    assert.deepEqual(calls, ['claim', 'cancel']);
    assert.equal(result, 'Cancelado sin gastar créditos.');
});

test('login occurs before reservation, one 10s draft is submitted, and saving retries without resubmitting', async t => {
    const steps = [];
    let authorized = false;
    let photo;
    let saves = 0;
    const notices = [];
    const settings = bridge(t);
    const result = await processVideo(link, async () => true, {
        ...settings, prepare:async source => {
            steps.push('trim');
            assert.equal(source, video);
            return edited;
        }, progress:(kind, title) => {
            assert.equal(kind, 'busy');
            notices.push(title);
        }, api:async (action, data, file) => {
            steps.push(data?.status || action);
            if (action === 'claim') return job;
            if (data?.status === 'succeeded') {
                assert.equal(file, edited);
                assert.equal(data.url, undefined);
                assert.equal(data.task_id, 'job-1');
                return {estado:++saves === 2 ? 'listo' : 'procesando'};
            }
        },
        run:args => {
            steps.push(args[0]);
            if (args[0] === 'who_am_i') return authorized ? valid : {ok:false};
            if (args[0] === 'login') return {ok:authorized = true};
            if (args[0] === 'image_to_video') {
                photo = args[4];
                assert.equal(existsSync(photo), true);
                assert.deepEqual(args.slice(5,13), ['--duration','10','--resolution','480p','--aspect_ratio','16:9','--imageCount','1']);
                assert.equal(args.at(-1), 'kling-45-preview-multi-image-ref-video-m-kling');
                return {body:{generationId:'job-1'}};
            }
            assert.deepEqual(args, ['query_tasks','job-1']);
            return {ok:true,body:{status:'succeed',works:[{url:video}]}};
        },
    });
    assert.equal(result, 'Video guardado en Haro.');
    assert.deepEqual(notices, ['Preparando el auto #4178', 'Verificando tu cuenta', 'Esperando autorización',
        'Enviando las tomas', 'Generando el video', 'Guardando en Haro', 'Reintentando la subida']);
    assert.deepEqual(steps, ['claim','who_am_i','login','who_am_i','reserve','image_to_video','submitted','query_tasks','trim','succeeded','succeeded']);
    assert.equal(existsSync(photo), false);
    assert.deepEqual(readdirSync(settings.folder), []);
});

test('a receipt from a previous interrupted request can only resume polling', async t => {
    const settings = bridge(t);
    writeFileSync(join(settings.folder, link.reference + '.receipt'), '{"generationId":"existing"}');
    await processVideo(link, async () => assert.fail('Unexpected charge'), {
        ...settings, api:async (action,data) => {
            if (action === 'claim') return {task_id:null};
            assert.equal(action,'report');
            assert.equal(data.task_id,'existing');
            return {estado:data.status === 'succeeded' ? 'listo' : 'procesando'};
        },
        run:args => {
            if (args[0] === 'who_am_i') return valid;
            assert.deepEqual(args, ['query_tasks','existing']);
            return {ok:true,body:{status:'completed',works:[{url:video}]}};
        },
    });
    assert.deepEqual(readdirSync(settings.folder), []);
});

test('an ambiguous submission is reported once and never repeated', async t => {
    const reports = [];
    await assert.rejects(processVideo(link, async () => true, {
        ...bridge(t), api:async (action,data) => {
            if (action === 'claim') return job;
            if (action === 'report') reports.push(data.status);
        },
        run:args => args[0] === 'who_am_i' ? valid : {ok:false, exit:3, status:400},
    }), /Sin confirmación/);
    assert.deepEqual(reports, ['unknown']);
});
