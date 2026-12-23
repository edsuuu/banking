/*
 * Grava um roteiro de tools/midia/roteiros, com navegador sem janela, em docs/evidencias/video/<roteiro>.mp4.
 *   node tools/midia/video.mjs extrato
 *
 * O roteiro exporta { como, confirma, cenas(filme) }. Os quadros vêm da própria página, nunca da tela do computador.
 */
import { execFileSync } from 'node:child_process';
import { access, mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { Produto } from './Produto.mjs';

class Filme {
    static SIZE = { width: 1440, height: 900 };

    static CURSOR = () => {
        const cursor = document.createElement('div');
        cursor.style.cssText = 'position:fixed;z-index:9999;left:0;top:0;width:22px;height:22px;margin:-11px;border-radius:50%;border:2px solid #0b1f4b;background:rgb(242 201 76/.75);pointer-events:none;translate:var(--x,720px) var(--y,450px);transition:scale .12s';
        cursor.setAttribute('aria-hidden', 'true');
        const move = ({ clientX, clientY }) => {
            cursor.style.setProperty('--x', `${clientX}px`);
            cursor.style.setProperty('--y', `${clientY}px`);
            sessionStorage.setItem('cursor', JSON.stringify({ clientX, clientY }));
        };

        addEventListener('mousemove', move, true);
        addEventListener('mousedown', () => (cursor.style.scale = '0.7'), true);
        addEventListener('mouseup', () => (cursor.style.scale = '1'), true);
        addEventListener('DOMContentLoaded', () => {
            document.documentElement.append(cursor);
            move(JSON.parse(sessionStorage.getItem('cursor') ?? '{"clientX":720,"clientY":450}'));
        });
    };

    frames = [];

    writes = [];

    constructor(page, folder) {
        this.page = page;
        this.folder = folder;
    }

    async record(scenes) {
        const session = await this.page.context().newCDPSession(this.page);

        session.on('Page.screencastFrame', ({ data, metadata, sessionId }) => {
            const file = `${this.folder}/${String(this.frames.length).padStart(5, '0')}.jpg`;
            this.frames.push({ file, at: metadata.timestamp });
            this.writes.push(writeFile(file, Buffer.from(data, 'base64')));
            session.send('Page.screencastFrameAck', { sessionId }).catch(() => {});
        });

        await session.send('Page.startScreencast', { format: 'jpeg', quality: 92, maxWidth: Filme.SIZE.width, maxHeight: Filme.SIZE.height });
        const started = Date.now() / 1000;
        await scenes(this);
        this.end = Date.now() / 1000;
        await session.send('Page.stopScreencast');
        await Promise.all(this.writes);
        this.started = started;
    }

    async point(locator) {
        await locator.scrollIntoViewIfNeeded();
        const box = await locator.boundingBox();
        await this.page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, { steps: 28 });
        await this.pause(250);
    }

    async click(locator) {
        await this.point(locator);
        await this.page.mouse.down();
        await this.pause(90);
        await this.page.mouse.up();
    }

    async type(locator, text) {
        await this.click(locator);
        await this.page.keyboard.type(text, { delay: 110 });
        await this.pause(300);
    }

    async pause(milliseconds) {
        await this.page.waitForTimeout(milliseconds);
    }

    async assemble(output) {
        const lines = this.frames.map(({ file, at }, index) => {
            const next = this.frames[index + 1]?.at ?? Math.max(this.end, at + 0.04);

            return `file '${file}'\nduration ${Math.max(0.001, next - at).toFixed(4)}`;
        });

        await writeFile(`${this.folder}/quadros.txt`, `${lines.join('\n')}\nfile '${this.frames.at(-1).file}'\n`);
        execFileSync('ffmpeg', [
            '-y', '-v', 'error', '-f', 'concat', '-safe', '0', '-i', `${this.folder}/quadros.txt`,
            '-vf', `fps=30,scale=${Filme.SIZE.width}:${Filme.SIZE.height}:force_original_aspect_ratio=decrease,pad=${Filme.SIZE.width}:${Filme.SIZE.height}:(ow-iw)/2:(oh-ih)/2`,
            '-c:v', 'libx264', '-preset', 'slow', '-crf', '20', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', '-map_metadata', '-1', output,
        ], { stdio: 'inherit' });
    }

    static check(file) {
        const report = JSON.parse(execFileSync('ffprobe', ['-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=codec_type,codec_name,width,height,nb_frames:format=duration', '-of', 'json', file], { encoding: 'utf8' }));

        if (report.streams[0]?.codec_type !== 'video' || !(Number(report.format.duration) > 0)) {
            throw new Error(`${file} saiu sem trilha de vídeo ou sem duração.`);
        }

        return `${file}: ${JSON.stringify({ ...report.streams[0], ...report.format })}`;
    }
}

const [name = ''] = process.argv.slice(2);
const script = `tools/midia/roteiros/${name}.mjs`;
const exists = /^[\w-]+$/.test(name) && (await access(script).then(() => true, () => false));

if (!exists) {
    console.error(`Não achei o roteiro ${script}.`);
    process.exit(1);
}

try {
    execFileSync('ffmpeg', ['-version'], { stdio: 'ignore' });
    execFileSync('ffprobe', ['-version'], { stdio: 'ignore' });
} catch {
    console.error('Falta o ffmpeg para montar o vídeo. Instale (no macOS, brew install ffmpeg) e rode de novo.');
    process.exit(1);
}

const { default: roteiro } = await import(`./roteiros/${name}.mjs`);
const folder = await mkdtemp('/private/tmp/banking-video-');
const produto = await Produto.open();
const output = `docs/evidencias/video/${name}.mp4`;

try {
    const page = await produto.page({ viewport: Filme.SIZE });
    await page.addInitScript(Filme.CURSOR);

    if (roteiro.como) {
        await produto.login(page, roteiro.como);
    }

    if (roteiro.confirma) {
        await produto.confirm(page);
    }

    const filme = new Filme(page, folder);
    await roteiro.antes?.(page);
    await filme.record(roteiro.cenas);
    await mkdir('docs/evidencias/video', { recursive: true });
    await filme.assemble(output);
    console.log(Filme.check(output));
} finally {
    await produto.close();
    await rm(folder, { recursive: true });
}

if (produto.problems.length > 0) {
    console.error(produto.problems.join('\n'));
    process.exitCode = 1;
}
