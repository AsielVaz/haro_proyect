
const test = require('node:test');
const assert = require('node:assert/strict');
const { mkdtempSync, writeFileSync, readdirSync, rmdirSync, existsSync } = require('node:fs');
const { join } = require('node:path');
const { spawnSync } = require('node:child_process');
const { tmpdir } = require('node:os');
const { parseLink, processVideo } = require('../resources/js/haro-kling.cjs');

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

function bridge(t) {
    const folder = mkdtempSync(join(tmpdir(), 'haro-test-'));
    t.after(() => rmdirSync(folder));
    return {folder, wait:async () => {}};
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
        ...settings, progress:(kind, title) => {
            assert.equal(kind, 'busy');
            notices.push(title);
        }, api:async (action, data) => {
            steps.push(data?.status || action);
            if (action === 'claim') return job;
            if (data?.status === 'succeeded') {
                assert.equal(data.url, video);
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
        'Enviando las tomas', 'Generando el video', 'Guardando en Haro', 'Guardando en Haro']);
    assert.deepEqual(steps, ['claim','who_am_i','login','who_am_i','reserve','image_to_video','submitted','query_tasks','succeeded','query_tasks','succeeded']);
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
