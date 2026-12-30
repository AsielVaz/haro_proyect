'use strict';

const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { spawnSync, execFileSync } = require('node:child_process');
const { createInterface } = require('node:readline/promises');
const { setTimeout: pause } = require('node:timers/promises');
const { createHash } = require('node:crypto');
const { gunzipSync } = require('node:zlib');

const home = path.join(process.platform === 'win32' ? process.env.LOCALAPPDATA : os.homedir(), process.platform === 'win32' ? 'HaroKling' : '.haro-kling');
const script = path.join(home, 'haro-kling.cjs');
const cliPath = path.join(home, 'cli.json');
const model = 'kling-video-v4_5_preview';
const sites = {
    web: 'https://seminuevosharo.mx/admin_ren/api/kling/equipo',
    local: 'http://127.0.0.1:8000/api/kling/equipo',
};

const native = ['preparar', 'escritorio', 'verificar'].includes(process.argv[2]);
const version = '0.5.15';
const cliRoot = path.join(home, 'kling-' + version);
const cliFile = path.join(cliRoot, 'dist', 'cli.js');
const integrity = '3dWTyZtyFQJGPrjZLR1yW+OLP27HhVvzygh8qLR5x671DEQv0hsF9UPTfT77DWeOCPJvX9/hEug5axsJqo31jA==';
const maxVideo = 100 * 1024 * 1024;
const mediaVersion = 'b6.1.1';
const ffmpeg = path.join(home, 'ffmpeg-' + mediaVersion + (process.platform === 'win32' ? '.exe' : ''));
const checksums = {
    'win32-x64':'8883a3dffbd0a16cf4ef95206ea05283f78908dbfb118f73c83f4951dcc06d77',
    'darwin-arm64':'8923876afa8db5585022d7860ec7e589af192f441c56793971276d450ed3bbfa',
    'darwin-x64':'929b375c1182d956c51f7ac25e0b2b0411fb01f6f407aa15c9758efeb4242106',
    'linux-arm64':'754a678672298bc68156adff58aa7385a592c2b30b1d0ae8750c45c915c4bac0',
    'linux-x64':'bfe8a8fc511530457b528c48d77b5737527b504a3797a9bc4866aeca69c2dffa',
};

async function downloadBytes(url, limit, redirect = 'error') {
    const response = await fetch(url, {redirect, signal:AbortSignal.timeout(150000)});
    if (!response.ok || !response.body || Number(response.headers.get('content-length')) > limit) {
        await response.body?.cancel();
        throw new Error('No se pudo descargar el archivo o excedió el tamaño permitido.');
    }
    const parts = [];
    let size = 0;
    for await (const chunk of response.body) {
        size += chunk.length;
        if (size > limit) throw new Error('El archivo supera el tamaño permitido.');
        parts.push(chunk);
    }
    return Buffer.concat(parts, size);
}

async function installEditor() {
    const platform = process.platform === 'win32' && process.arch === 'arm64' ? 'win32-x64' : process.platform + '-' + process.arch;
    const digest = checksums[platform];
    if (!digest) throw new Error('Este equipo no admite el editor de video de Haro.');
    notify('busy', 'Preparando el editor de video', 'Comprobando las herramientas para recortar el inicio del video.');
    const check = file => execFileSync(file, ['-version'], {timeout:15000, windowsHide:true, stdio:'ignore'});
    if (fs.existsSync(ffmpeg)) {
        try { check(ffmpeg); return; } catch { /* Reparar la instalación. */ }
    }
    const url = 'https://github.com/eugeneware/ffmpeg-static/releases/download/' + mediaVersion + '/ffmpeg-' + platform + '.gz';
    const data = await downloadBytes(url, 40 * 1024 * 1024, 'follow');
    if (createHash('sha256').update(data).digest('hex') !== digest) throw new Error('La descarga del editor de video no es válida.');
    const stage = fs.mkdtempSync(path.join(home, 'editor-'));
    const target = path.join(stage, path.basename(ffmpeg));
    try {
        fs.writeFileSync(target, gunzipSync(data, {maxOutputLength:200 * 1024 * 1024}), {mode:0o700});
        check(target);
        fs.renameSync(target, ffmpeg);
    } finally {
        fs.rmSync(target, {force:true});
        fs.rmdirSync(stage);
    }
}

function trimVideo(original, editor = ffmpeg) {
    if (original.length > maxVideo || original.toString('ascii', 4, 8) !== 'ftyp') throw new Error('Kling no entregó un video MP4 válido.');
    const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'haro-video-'));
    const input = path.join(temp, 'original.mp4');
    const output = path.join(temp, 'recorte.mp4');
    try {
        fs.writeFileSync(input, original, {mode:0o600});
        // Decodificar hasta 1 s para que el corte no dependa del fotograma clave anterior.
        const result = spawnSync(editor, [
            '-nostdin', '-hide_banner', '-loglevel', 'error', '-xerror', '-abort_on', 'empty_output_stream',
            '-protocol_whitelist', 'file', '-f', 'mov', '-i', input, '-ss', '1.000', '-t', '9.000',
            '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1', '-map_chapters', '-1',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '18', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '160k', '-movflags', '+faststart', output,
        ], {timeout:120000, windowsHide:true, stdio:'ignore'});
        if (result.status !== 0 || !fs.existsSync(output) || fs.statSync(output).size > maxVideo) {
            throw new Error('No se pudo recortar el video. Vuelve a abrir el pedido para reintentar sin generar otro.');
        }
        return fs.readFileSync(output);
    } finally {
        fs.rmSync(input, {force:true});
        fs.rmSync(output, {force:true});
        fs.rmdirSync(temp);
    }
}

async function prepareVideo(url, progress) {
    const source = new URL(url);
    if (source.protocol !== 'https:' || source.username || source.password || source.port ||
        !/\.(klingai\.com|kling\.ai|kwai\.net|kwaicdn\.com|kwai-pro\.com)$/i.test(source.hostname)) {
        throw new Error('El enlace de descarga de Kling no es válido.');
    }
    progress('busy', 'Descargando el video', 'Kling terminó de generar el video.');
    const original = await downloadBytes(source, maxVideo);
    progress('busy', 'Recortando el video', 'Quitando el primer segundo para eliminar la transición inicial.');
    return trimVideo(original);
}

async function installCli() {
    fs.mkdirSync(home, {recursive:true, mode:0o700});
    const staging = fs.mkdtempSync(path.join(home, 'install-'));
    try {
        const url = 'https://registry.npmjs.org/@klingai/cli-global/-/cli-global-' + version + '.tgz';
        const response = await fetch(url, {redirect:'error', signal:AbortSignal.timeout(90000)});
        if (!response.ok) throw new Error('No se pudo descargar Kling CLI.');
        const bytes = Buffer.from(await response.arrayBuffer());
        if (require('node:crypto').createHash('sha512').update(bytes).digest('base64') !== integrity) {
            throw new Error('La descarga de Kling CLI no coincide con la versión esperada.');
        }
        const tar = process.platform === 'win32' ? path.join(process.env.SystemRoot, 'System32', 'tar.exe') : '/usr/bin/tar';
        execFileSync(tar, ['-xzf', '-', '-C', staging, '--strip-components', '1',
            'package/dist/cli.js', 'package/package.json'], {input:bytes, windowsHide:true, timeout:20000});
        const result = execFileSync(process.execPath, [path.join(staging, 'dist', 'cli.js'), '--version'],
            {encoding:'utf8', windowsHide:true, timeout:15000});
        if (!result.includes(version)) throw new Error('Kling CLI no se pudo verificar.');
        fs.mkdirSync(path.join(cliRoot, 'dist'), {recursive:true});
        for (const name of ['package.json', 'dist/cli.js']) fs.renameSync(path.join(staging, name), path.join(cliRoot, name));
    } finally {
        if (path.dirname(path.resolve(staging)) === path.resolve(home) && path.basename(staging).startsWith('install-')) {
            fs.rmSync(staging, {recursive:true, force:true});
        }
    }
}

// El instalador con terminal se conserva solo para escritorios Linux.
async function install() {
    if (process.platform !== 'linux') throw new Error('Descarga el instalador gráfico desde el panel de Haro.');
    fs.mkdirSync(home, {recursive:true, mode:0o700});
    await installEditor();
    const entry = '@klingai/cli-global/dist/cli.js';
    let cli = path.join(execFileSync('npm', ['root','-g'], {encoding:'utf8'}).trim(), entry);
    if (!fs.existsSync(cli)) {
        execFileSync('npm', ['install','--prefix',home,'--no-save','--no-fund','--no-audit','--ignore-scripts',
            '--registry=https://registry.npmjs.org','@klingai/cli-global@' + version], {timeout:120000});
        cli = path.join(home, 'node_modules', entry);
    }
    fs.writeFileSync(cliPath, JSON.stringify({cli}), {mode:0o600});
    if (__filename !== script) fs.copyFileSync(__filename, script);
    const folder = path.join(process.env.XDG_DATA_HOME || path.join(os.homedir(), '.local/share'), 'applications');
    fs.mkdirSync(folder, {recursive:true});
    fs.writeFileSync(path.join(folder, 'harokling.desktop'), [
        '[Desktop Entry]', 'Type=Application', 'Name=Haro Kling', 'Terminal=true', 'NoDisplay=true',
        'Exec="' + process.execPath + '" "' + script + '" abrir %u', 'MimeType=x-scheme-handler/harokling;', '',
    ].join('\n'));
    execFileSync('xdg-mime', ['default', 'harokling.desktop', 'x-scheme-handler/harokling']);
    console.log('Haro Kling instalado. Vuelve a Haro y elige las tomas del auto.');
}

function parseLink(link) {
    const match = /^harokling:\/\/video\/(web|local)\/([1-9][0-9]{0,11})\/([a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12})\/([a-f0-9]{64})\/?$/.exec(link);
    if (!match) throw new Error('El enlace de Haro no es válido.');
    return {endpoint:sites[match[1]], auto:Number(match[2]), reference:match[3], ticket:match[4]};
}

function kling(args, receipt) {
    const cli = native ? cliFile : JSON.parse(fs.readFileSync(cliPath, 'utf8')).cli;
    const result = spawnSync(process.execPath, [cli, ...args, '--quiet'], {
        encoding:'utf8', timeout:args[0] === 'login' ? 320000 : 160000,
        maxBuffer:4 * 1024 * 1024, windowsHide:true,
        env:receipt ? {...process.env, KLING_BATCH_RECEIPT_FILE:receipt} : process.env,
    });
    let response;
    try { response = JSON.parse(result.stdout); } catch { response = {}; }
    return {...response, exit:result.status};
}

function notify(kind, title, detail, button = '') {
    if (native) process.stdout.write(JSON.stringify({kind, title, detail, button}) + '\n');
    else if (kind === 'busy') console.log(title);
}

async function authorize(run, ask, progress = notify) {
    progress('busy', 'Verificando tu cuenta', 'Estamos comprobando la sesión de Kling en este equipo.');
    let info = run(['who_am_i', '--tools', 'image_to_video']);
    if (!info.ok) {
        const yes = await ask('No se pudo validar tu cuenta. ¿Iniciar sesión de Kling en el navegador? [s/N] ', 'Iniciar sesión', 'Autoriza tu cuenta de Kling en el navegador. Tus credenciales quedan en este equipo.', 'Abrir navegador');
        if (!yes) return false;
        progress('busy', 'Esperando autorización', 'Inicia sesión en Kling en el navegador y regresa a esta ventana.');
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

function apiFor({endpoint, auto, reference, ticket}, send = fetch) {
    let token = ticket;
    return async (action, payload = {}, clip = null) => {
        const fields = {action, auto, reference, ...payload};
        if (action === 'claim') fields.clip = 'trim-1s';
        const headers = {Accept:'application/json', Authorization:'Bearer ' + token};
        let body;
        if (clip) {
            body = new FormData();
            for (const [key, value] of Object.entries(fields)) body.append(key, String(value));
            body.append('video', new Blob([clip], {type:'video/mp4'}), 'video.mp4');
        } else {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(fields);
        }
        const response = await send(endpoint, {
            method:'POST', redirect:'error', signal:AbortSignal.timeout(clip ? 180000 : 90000), headers, body,
        });
        if (!response.ok) throw new Error('Vuelve a abrir el pedido desde Haro. No se pudo verificar el permiso.');
        const data = await response.json();
        if (!data.ok) throw new Error('Haro cerró este pedido o ya lo está procesando.');
        if (action === 'claim') {
            if (data.clip !== 'trim-1s') throw new Error('Actualiza el servidor de Haro para recibir videos recortados antes de generar.');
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

async function processVideo(link, ask, {run = kling, api = apiFor(link), wait = pause, folder = home, progress = notify, prepare = prepareVideo} = {}) {
    progress('busy', 'Preparando el auto #' + link.auto, 'Recuperando las tomas seleccionadas en Haro.');
    const job = await api('claim');
    const receipt = path.join(folder, link.reference + '.receipt');
    const fresh = Boolean(job.image);
    let id = job.task_id || readReceipt(receipt);
    if (fresh) {
        if (id) throw new Error('Ya existe un recibo de Kling para este pedido.');
        if (!await ask('¿Generar un video con los créditos de Kling de este equipo? [s/N] ',
            'Video del auto #' + link.auto, 'Kling 4.5 Preview  ·  9 s finales  ·  480p  ·  Horizontal\nSe usarán créditos de tu cuenta de Kling.', 'Generar video')) {
            await api('cancel');
            return 'Cancelado sin gastar créditos.';
        }
    }
    if (!await authorize(run, ask, progress)) {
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
            progress('busy', 'Enviando las tomas', 'Estamos entregando las fotos a Kling para crear el video.');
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
    const report = (status, clip) => api('report', {status, task_id:id}, clip);
    if (fresh || !job.task_id) await report('submitted');
    progress('busy', 'Generando el video', 'Puedes minimizar esta ventana. Te avisaremos cuando el video esté en la galería.');
    const end = Date.now() + 23 * 3600000;
    let errors = 0;
    let clip;
    while (Date.now() < end) {
        await wait(12000);
        let failed = false;
        if (!clip) {
            const result = run(['query_tasks', id]);
            const body = result.body || {};
            if (!result.ok || (body.generationId ?? body.generation_id ?? id) !== id) {
                if (++errors > 6) break;
                continue;
            }
            const status = String(body.status).toLowerCase();
            failed = ['failed','fail','cancelled','canceled','rejected','error','expired'].includes(status);
            if (['succeed','succeeded','success','completed','partial_completed'].includes(status)) {
                const work = body.works?.[0];
                clip = await prepare(work?.urlWithoutWatermark || work?.url, progress);
                progress('busy', 'Guardando en Haro', 'Subiendo el video recortado a la galería del auto #' + link.auto + '.');
                errors = 0;
            }
        }
        try {
            const saved = await report(failed ? 'failed' : clip ? 'succeeded' : 'processing', clip);
            if (failed || saved.estado === 'listo' || saved.estado === 'error') {
                fs.rmSync(receipt, {force:true});
                if (saved.estado !== 'listo') return 'No se completó el video. Consulta el panel de Haro.';
                return 'Video guardado en Haro.';
            }
            if (clip) {
                if (++errors > 6) break;
            } else errors = 0;
        } catch {
            if (++errors > 6) break;
        }
        if (clip) progress('busy', 'Reintentando la subida', 'Se volverá a enviar el mismo video recortado sin generar otro.');
    }
    throw new Error('Seguimiento interrumpido. Reabre el pedido en Haro para consultar el mismo video.');
}

async function desktop() {
    const rl = createInterface({input:process.stdin, terminal:false});
    const incoming = rl[Symbol.asyncIterator]();
    try {
        const link = parseLink((await incoming.next()).value);
        const result = await processVideo(link, async (_, title, detail, button) => {
            notify('ask', title, detail, button);
            return (await incoming.next()).value === 'yes';
        });
        if (result === 'Video guardado en Haro.') notify('done', 'Video guardado', 'Ya puedes ver el video en la galería del auto #' + link.auto + '.');
        else if (result.includes('ancelad')) notify('cancel', 'Pedido cancelado', result);
        else notify('error', 'No se completó el video', result);
    } finally {
        rl.close();
    }
}

async function main() {
    if (Number(process.versions.node.split('.')[0]) < 20) throw new Error('Instala Node.js 20 o posterior.');
    const [action, uri, ...extra] = process.argv.slice(2);
    if (action === 'preparar') {
        notify('busy', 'Instalando Kling CLI', 'Descargando y verificando las herramientas para tus videos.');
        await installCli();
        await installEditor();
        return notify('done', 'Haro Kling está listo', 'Vuelve a Haro, selecciona las fotos del auto y pulsa «Abrir Kling».');
    }
    if (action === 'escritorio') return desktop();
    if (action === 'verificar') {
        if (!await authorize(kling, async () => false)) throw new Error('Kling CLI sin sesión activa.');
        return notify('done', 'Kling conectado', 'Puedes generar videos con esta cuenta.');
    }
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

module.exports = {parseLink, processVideo, apiFor, trimVideo, prepareVideo};
if (require.main === module) main().catch(async error => {
    if (native) {
        const installing = process.argv[2] === 'preparar';
        const safe = /^[A-ZÁÉÍÓÚÑ]/.test(error.message) && !/https?:|[\\\/]|^Command failed|ENOENT|EACCES/.test(error.message);
        notify('error', installing ? 'Instalación incompleta' : 'No se pudo continuar',
            safe ? error.message : installing ? 'Revisa tu conexión y vuelve a ejecutar el instalador.' : 'Revisa tu conexión. Puedes reabrir el pedido desde el panel de Haro.');
        process.exitCode = 1;
        return;
    }
    console.error(error.message.startsWith('Command failed') ? 'No se pudo instalar Haro Kling. Revisa Node.js y npm.' : error.message);
    process.exitCode = 1;
    if (process.argv[2] === 'abrir') await pause(10000);
});
