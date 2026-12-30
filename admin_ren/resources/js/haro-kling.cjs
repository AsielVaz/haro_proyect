'use strict';

const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { spawnSync, execFileSync } = require('node:child_process');
const { createInterface } = require('node:readline/promises');
const { setTimeout: pause } = require('node:timers/promises');

const home = path.join(process.platform === 'win32' ? process.env.LOCALAPPDATA : os.homedir(), process.platform === 'win32' ? 'HaroKling' : '.haro-kling');
const script = path.join(home, 'haro-kling.cjs');
const cliPath = path.join(home, 'cli.json');
const model = 'kling-video-v4_5_preview';
const sites = {
    web: 'https://seminuevosharo.mx/admin_ren/api/kling/equipo',
    local: 'http://127.0.0.1:8000/api/kling/equipo',
};

function register() {
    const node = process.execPath;
    const args = '"' + node + '" "' + script + '" abrir ';
    if (process.platform === 'win32') {
        const key = 'HKCU\\Software\\Classes\\harokling';
        const reg = path.join(process.env.SystemRoot, 'System32', 'reg.exe');
        const set = (suffix, value, name) => execFileSync(reg,
            ['add', key + suffix, ...(name ? ['/v', name] : ['/ve']), '/t', 'REG_SZ', '/d', value, '/f'], {stdio: 'ignore'});
        set('', 'URL:Haro Kling');
        set('', '', 'URL Protocol');
        set('\\shell\\open\\command', args + '"%1"');
    } else if (process.platform === 'linux') {
        const folder = path.join(process.env.XDG_DATA_HOME || path.join(os.homedir(), '.local/share'), 'applications');
        fs.mkdirSync(folder, { recursive: true });
        fs.writeFileSync(path.join(folder, 'harokling.desktop'), [
            '[Desktop Entry]', 'Type=Application', 'Name=Haro Kling', 'Terminal=true', 'NoDisplay=true',
            'Exec=' + args + '%u', 'MimeType=x-scheme-handler/harokling;', '',
        ].join('\n'));
        execFileSync('xdg-mime', ['default', 'harokling.desktop', 'x-scheme-handler/harokling']);
    } else if (process.platform === 'darwin') {
        const app = path.join(home, 'Haro Kling.app');
        const source = [
            'on open location theLink',
            'set runCommand to quoted form of ' + JSON.stringify(node) + ' & " " & quoted form of ' + JSON.stringify(script) + ' & " abrir " & quoted form of theLink',
            'tell application "Terminal"', 'activate', 'do script runCommand', 'end tell', 'end open location',
        ].join('\n');
        execFileSync('/usr/bin/osacompile', ['-o', app, '-e', source]);
        const plist = path.join(app, 'Contents/Info.plist');
        const types = [{CFBundleURLName:'mx.seminuevosharo.kling', CFBundleURLSchemes:['harokling']}];
        execFileSync('/usr/bin/plutil', ['-replace', 'CFBundleURLTypes', '-json', JSON.stringify(types), plist]);
        execFileSync('/usr/bin/codesign', ['--force', '--sign', '-', app]);
        execFileSync('/System/Library/Frameworks/CoreServices.framework/Frameworks/LaunchServices.framework/Support/lsregister', ['-f', app]);
    } else {
        throw new Error('Sistema no compatible.');
    }
}

function install() {
    fs.mkdirSync(home, {recursive:true, mode:0o700});
    const npm = process.platform === 'win32'
        ? [process.execPath, path.join(path.dirname(process.execPath), 'node_modules/npm/bin/npm-cli.js')]
        : ['npm'];
    const runNpm = (...args) => execFileSync(npm[0], [...npm.slice(1), ...args], {encoding:'utf8', timeout:120000});
    const entry = '@klingai/cli-global/dist/cli.js';
    let cli = path.join(runNpm('root', '-g').trim(), entry);
    if (!fs.existsSync(cli)) {
        console.log('Instalando Kling CLI en tu perfil…');
        runNpm('install', '--prefix', home, '--no-save', '--no-fund', '--no-audit', '--ignore-scripts',
            '--registry=https://registry.npmjs.org', '@klingai/cli-global@0.5.15');
        cli = path.join(home, 'node_modules', entry);
    }
    execFileSync(process.execPath, [cli, '--version'], {stdio:'inherit'});
    fs.writeFileSync(cliPath, JSON.stringify({cli}), {mode:0o600});
    if (__filename !== script) fs.copyFileSync(__filename, script);
    register();
    console.log('Haro Kling instalado. Vuelve a Haro y elige las tomas del auto.');
}

function parseLink(link) {
    const match = /^harokling:\/\/video\/(web|local)\/([1-9][0-9]{0,11})\/([a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12})\/([a-f0-9]{64})\/?$/.exec(link);
    if (!match) throw new Error('El enlace de Haro no es válido.');
    return {endpoint:sites[match[1]], auto:Number(match[2]), reference:match[3], ticket:match[4]};
}

function kling(args, receipt) {
    const {cli} = JSON.parse(fs.readFileSync(cliPath, 'utf8'));
    const result = spawnSync(process.execPath, [cli, ...args, '--quiet'], {
        encoding:'utf8', timeout:args[0] === 'login' ? 320000 : 160000,
        maxBuffer:4 * 1024 * 1024, windowsHide:true,
        env:receipt ? {...process.env, KLING_BATCH_RECEIPT_FILE:receipt} : process.env,
    });
    let response;
    try { response = JSON.parse(result.stdout); } catch { response = {}; }
    return {...response, exit:result.status};
}

async function authorize(run, ask) {
    let info = run(['who_am_i', '--tools', 'image_to_video']);
    if (!info.ok) {
        const yes = await ask('No se pudo validar tu cuenta. ¿Iniciar sesión de Kling en el navegador? [s/N] ');
        if (!yes) return false;
        console.log('Autoriza Kling en el navegador y regresa a esta ventana.');
        if (!run(['login']).ok) throw new Error('No se completó el inicio de sesión en Kling.');
        info = run(['who_am_i', '--tools', 'image_to_video']);
    }
    const spec = info.body?.availableModels?.image_to_video?.models?.find(item => item.model === model);
    const supports = (key, value) => spec?.arguments?.find(arg => arg.name === key)?.allowedValues?.includes(value);
    if (!supports('resolution','480p') || !supports('duration','10') || !supports('aspect_ratio','16:9')) {
        throw new Error('No se pudo comprobar Kling 4.5 Preview a 480p y 10 s en esta cuenta.');
    }
    return true;
}

function apiFor({endpoint, auto, reference, ticket}) {
    let token = ticket;
    return async (action, payload = {}) => {
        const response = await fetch(endpoint, {
            method:'POST', redirect:'error', signal:AbortSignal.timeout(90000),
            headers:{'Content-Type':'application/json', Accept:'application/json', Authorization:'Bearer ' + token},
            body:JSON.stringify({action, auto, reference, ...payload}),
        });
        if (!response.ok) throw new Error('Vuelve a abrir el pedido desde Haro. No se pudo verificar el permiso.');
        const data = await response.json();
        if (!data.ok) throw new Error('Haro cerró este pedido o ya lo está procesando.');
        if (action === 'claim') {
            if (data.auto !== auto || data.reference !== reference || !/^[a-f0-9]{64}$/.test(data.session)) {
                throw new Error('Respuesta de Haro no válida.');
            }
            token = data.session;
        }
        return data;
    };
}

function readReceipt(file) {
    try { return JSON.parse(fs.readFileSync(file, 'utf8')).generationId; } catch { return null; }
}

function submitArgs(job, photo) {
    if (typeof job.prompt !== 'string' || !job.prompt || job.prompt.startsWith('-') || job.prompt.length > 4500) {
        throw new Error('Instrucciones de video no válidas.');
    }
    const args = ['image_to_video', '--model', model, '--image', photo, '--duration', '10',
        '--resolution', '480p', '--aspect_ratio', '16:9', '--imageCount', '1', '--prompt', job.prompt];
    if (job.multiple) args.push('--workflowSource', 'kling-45-preview-multi-image-ref-video-m-kling');
    return args;
}

async function processVideo(link, ask, {run = kling, api = apiFor(link), wait = pause, folder = home} = {}) {
    const job = await api('claim');
    const receipt = path.join(folder, link.reference + '.receipt');
    const fresh = Boolean(job.image);
    let id = job.task_id || readReceipt(receipt);
    if (fresh) {
        if (id) throw new Error('Ya existe un recibo de Kling para este pedido.');
        console.log('Haro · Auto #' + link.auto + ' · Kling 4.5 Preview · 10 s · 480p · 16:9');
        if (!await ask('¿Generar un video con los créditos de Kling de este equipo? [s/N] ')) {
            await api('cancel');
            return 'Cancelado sin gastar créditos.';
        }
    }
    if (!await authorize(run, ask)) {
        if (fresh) await api('cancel');
        return 'Inicio de sesión cancelado.';
    }
    if (fresh) {
        const bytes = Buffer.from(job.image, 'base64');
        if (bytes.length > 30 * 1024 * 1024 || !(bytes.subarray(0,3).equals(Buffer.from([255,216,255])) ||
            bytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10])))) {
            throw new Error('Referencia de fotos no válida.');
        }
        const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'haro-kling-'));
        const file = path.join(temp, job.type === 'png' ? 'foto.png' : 'foto.jpg');
        try {
            fs.writeFileSync(file, bytes, {mode:0o600});
            const args = submitArgs(job, file);
            await api('reserve');
            console.log('Enviando las tomas a Kling…');
            const response = run(args, receipt);
            const body = response.body || {};
            id = body.generationId || body.generation_id || readReceipt(receipt);
            if (!id && response.exit !== 3 && response.ok === false && [400,401,402,403,413,422,429].includes(response.status)
                && body.status !== 'submitted' && !Number(body.creditsConsumed ?? body.credits_consumed ?? 0)) {
                await api('report', {status:'rejected'});
                throw new Error('Kling rechazó el pedido. Revisa tu cuenta y saldo.');
            }
            if (id) fs.writeFileSync(receipt, JSON.stringify({generationId:id}), {mode:0o600});
        } finally {
            fs.rmSync(file, {force:true});
            fs.rmdirSync(temp);
        }
    }
    if (typeof id !== 'string' || !id || id.length > 4096 || /^-|\s/.test(id)) {
        await api('report', {status:'unknown'});
        throw new Error('Sin confirmación de Kling. Revisa la cuenta antes de solicitar otro video.');
    }
    const report = (status, url) => api('report', {status, task_id:id, url});
    if (fresh || !job.task_id) await report('submitted');
    console.log('Kling está trabajando. Deja abierta esta ventana hasta que se guarde el video.');
    const end = Date.now() + 23 * 3600000;
    let errors = 0;
    while (Date.now() < end) {
        await wait(12000);
        const result = run(['query_tasks', id]);
        const body = result.body || {};
        if (!result.ok || (body.generationId ?? body.generation_id ?? id) !== id) {
            if (++errors > 6) break;
            continue;
        }
        const status = String(body.status).toLowerCase();
        const done = ['succeed','succeeded','success','completed','partial_completed'].includes(status);
        const failed = ['failed','fail','cancelled','canceled','rejected','error','expired'].includes(status);
        const work = body.works?.[0];
        try {
            const saved = await report(failed ? 'failed' : done ? 'succeeded' : 'processing',
                done ? work?.urlWithoutWatermark || work?.url : undefined);
            if (failed || saved.estado === 'listo' || saved.estado === 'error') {
                fs.rmSync(receipt, {force:true});
                return saved.estado === 'listo' ? 'Video guardado en Haro.' : 'No se completó el video. Consulta el panel de Haro.';
            }
            errors = 0;
        } catch {
            if (++errors > 6) break;
        }
    }
    throw new Error('Seguimiento interrumpido. Reabre el pedido en Haro para consultar el mismo video.');
}

async function main() {
    if (Number(process.versions.node.split('.')[0]) < 20) throw new Error('Instala Node.js 20 o posterior.');
    const [action, uri, ...extra] = process.argv.slice(2);
    if (action === 'instalar' && !uri) return install();
    if (action === 'comprobar' && !uri) {
        if (!await authorize(kling, async () => false)) throw new Error('Kling CLI sin sesión activa.');
        return console.log('Kling CLI conectado. Formato verificado sin generar un video.');
    }
    if (action !== 'abrir' || !uri || extra.length) throw new Error('Usa node haro-kling.cjs instalar');
    const link = parseLink(uri);
    const rl = createInterface({input:process.stdin, output:process.stdout});
    try {
        console.log(await processVideo(link, async q => /^s[ií]?$/i.test((await rl.question(q)).trim())));
    } finally { rl.close(); }
    await pause(4000);
}

module.exports = {parseLink, processVideo, apiFor};
if (require.main === module) main().catch(async error => {
    console.error(error.message.startsWith('Command failed') ? 'No se pudo instalar Haro Kling. Revisa Node.js y npm.' : error.message);
    process.exitCode = 1;
    if (process.argv[2] === 'abrir') await pause(10000);
});
