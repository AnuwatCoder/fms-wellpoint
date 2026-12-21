import { createHash } from 'node:crypto';
import { spawn } from 'node:child_process';
import { watch } from 'node:fs';
import { mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { build, context } from 'esbuild';

const projectRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const buildRoot = path.join(projectRoot, 'public', 'build');
const assetsRoot = path.join(buildRoot, 'assets');
const cssOutput = path.join(assetsRoot, 'app.css');
const manifestPath = path.join(buildRoot, 'manifest.json');
const serviceWorkerSource = path.join(projectRoot, 'resources', 'js', 'sw.js');
const serviceWorkerOutput = path.join(projectRoot, 'public', 'sw.js');
const tailwindCli = path.join(projectRoot, 'node_modules', '@tailwindcss', 'cli', 'dist', 'index.mjs');
const watchMode = process.argv.includes('--watch');

const entryPoints = {
    app: 'resources/js/app.js',
    offline: 'resources/js/offline.js',
    passkeys: 'resources/js/passkeys.js',
};
const configuredEntries = new Set(Object.values(entryPoints));

let latestMetafile;
let manifestQueue = Promise.resolve();

function normalizePath(file) {
    return file.split(path.sep).join('/');
}

function assertBuildDirectoryIsSafe() {
    const relative = path.relative(projectRoot, buildRoot);

    if (relative.startsWith('..') || path.isAbsolute(relative) || normalizePath(relative) !== 'public/build') {
        throw new Error(`Refusing to clean unexpected build directory: ${buildRoot}`);
    }
}

async function cleanBuild() {
    assertBuildDirectoryIsSafe();
    await rm(buildRoot, { recursive: true, force: true });
    await mkdir(assetsRoot, { recursive: true });
}

function runTailwind({ minify = false, watch: shouldWatch = false } = {}) {
    const argumentsList = [
        tailwindCli,
        '-i',
        path.join(projectRoot, 'resources', 'css', 'app.css'),
        '-o',
        cssOutput,
    ];

    if (minify) {
        argumentsList.push('--minify');
    }

    if (shouldWatch) {
        argumentsList.push('--watch');
    }

    const processHandle = spawn(process.execPath, argumentsList, {
        cwd: projectRoot,
        stdio: 'inherit',
    });

    if (shouldWatch) {
        return processHandle;
    }

    return new Promise((resolve, reject) => {
        processHandle.once('error', reject);
        processHandle.once('exit', code => {
            if (code === 0) {
                resolve();
            } else {
                reject(new Error(`Tailwind CLI exited with code ${code}.`));
            }
        });
    });
}

function esbuildOptions({ minify = false, watch: shouldWatch = false } = {}) {
    const options = {
        absWorkingDir: projectRoot,
        assetNames: 'assets/[name]-[hash]',
        bundle: true,
        chunkNames: 'chunks/[name]-[hash]',
        entryNames: '[name]',
        entryPoints,
        format: 'esm',
        logLevel: 'info',
        metafile: true,
        minify,
        outdir: normalizePath(path.relative(projectRoot, assetsRoot)),
        platform: 'browser',
        sourcemap: shouldWatch,
        splitting: true,
        target: ['es2022'],
    };

    if (shouldWatch) {
        options.plugins = [{
            name: 'wellpoint-manifest',
            setup(builder) {
                builder.onEnd(async result => {
                    if (result.errors.length === 0) {
                        latestMetafile = result.metafile;
                        await queueManifestWrite();
                    }
                });
            },
        }];
    }

    return options;
}

function absoluteOutputPath(outputPath) {
    return path.isAbsolute(outputPath) ? outputPath : path.resolve(projectRoot, outputPath);
}

function buildRelativePath(outputPath) {
    const relative = normalizePath(path.relative(buildRoot, absoluteOutputPath(outputPath)));

    if (relative.startsWith('../') || ! relative.startsWith('assets/')) {
        throw new Error(`Unexpected esbuild output path: ${outputPath}`);
    }

    return relative;
}

async function fileVersion(file) {
    return createHash('sha256').update(await readFile(file)).digest('hex').slice(0, 12);
}

function resolveImport(outputPath, importPath, outputFiles) {
    const fromProject = absoluteOutputPath(importPath);
    const fromOutput = path.resolve(path.dirname(absoluteOutputPath(outputPath)), importPath);

    return outputFiles.get(fromProject) ?? outputFiles.get(fromOutput);
}

async function createManifest(metafile) {
    if (! metafile) {
        throw new Error('esbuild did not return build metadata.');
    }

    const outputFiles = new Map(
        Object.keys(metafile.outputs).map(outputPath => [absoluteOutputPath(outputPath), buildRelativePath(outputPath)]),
    );
    const records = new Map();
    const entryRecords = new Map();

    for (const [outputPath, output] of Object.entries(metafile.outputs)) {
        const file = buildRelativePath(outputPath);

        if (! file.endsWith('.js')) {
            continue;
        }

        const imports = output.imports
            .filter(item => ! item.external)
            .map(item => resolveImport(outputPath, item.path, outputFiles))
            .filter(Boolean)
            .sort();
        const record = {
            file,
            imports,
            version: await fileVersion(absoluteOutputPath(outputPath)),
        };

        records.set(file, record);

        if (output.entryPoint && configuredEntries.has(normalizePath(output.entryPoint))) {
            const source = normalizePath(path.relative(projectRoot, path.resolve(projectRoot, output.entryPoint)));
            entryRecords.set(source, { ...record, isEntry: true });
        }
    }

    const cssRecord = {
        file: 'assets/app.css',
        imports: [],
        isEntry: true,
        version: await fileVersion(cssOutput),
    };
    const assetRecords = [cssRecord, ...records.values()].sort((left, right) => left.file.localeCompare(right.file));
    const buildVersion = createHash('sha256')
        .update(assetRecords.map(record => `${record.file}:${record.version}`).join('|'))
        .digest('hex')
        .slice(0, 12);
    const manifest = {
        _format: 'tailwind-cli-esbuild',
        _version: buildVersion,
        'resources/css/app.css': cssRecord,
    };

    for (const source of Object.values(entryPoints).sort()) {
        const record = entryRecords.get(source);

        if (! record) {
            throw new Error(`Missing esbuild entry in metadata: ${source}`);
        }

        manifest[source] = record;
    }

    const entryFiles = new Set([...entryRecords.values()].map(entry => entry.file));

    for (const [file, record] of [...records].sort(([left], [right]) => left.localeCompare(right))) {
        if (! entryFiles.has(file)) {
            manifest[file] = record;
        }
    }

    manifest._assets = assetRecords.map(record => ({ file: record.file, version: record.version }));

    return manifest;
}

async function writeManifestAndServiceWorker() {
    const manifest = await createManifest(latestMetafile);
    const serviceWorker = (await readFile(serviceWorkerSource, 'utf8'))
        .replaceAll('__BUILD_VERSION__', manifest._version);

    await writeFile(manifestPath, `${JSON.stringify(manifest, null, 2)}\n`);
    await writeFile(serviceWorkerOutput, serviceWorker);
}

function queueManifestWrite() {
    manifestQueue = manifestQueue.then(writeManifestAndServiceWorker);

    return manifestQueue;
}

async function buildAssets() {
    await cleanBuild();
    await runTailwind({ minify: true });
    const result = await build(esbuildOptions({ minify: true }));
    latestMetafile = result.metafile;
    await queueManifestWrite();
}

async function watchAssets() {
    await cleanBuild();
    await runTailwind();

    const esbuildContext = await context(esbuildOptions({ watch: true }));
    await esbuildContext.watch();
    const cssWatcher = watch(assetsRoot, (eventType, file) => {
        if (file === 'app.css' && latestMetafile) {
            void queueManifestWrite();
        }
    });
    const tailwindProcess = runTailwind({ watch: true });

    const stop = async () => {
        cssWatcher.close();
        tailwindProcess.kill();
        await esbuildContext.dispose();
    };

    process.once('SIGINT', async () => {
        await stop();
        process.exit(0);
    });
    process.once('SIGTERM', async () => {
        await stop();
        process.exit(0);
    });

    tailwindProcess.once('exit', code => {
        if (code && code !== 0) {
            console.error(`Tailwind CLI exited with code ${code}.`);
            process.exitCode = code;
        }
    });
}

if (watchMode) {
    await watchAssets();
} else {
    await buildAssets();
}
