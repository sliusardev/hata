/*
 * Copies the documents that live beside the code (docs/installing.md, docs/theme-guide.md, docs/specs/*.md, docs/decisions.md)
 * into the site's content, so each has one source: the file in the repository. A page gets its title from the
 * document's first heading; links between the documents become links between the pages, and a "<" outside code is
 * escaped, because the documents are plain Markdown and the site would read `<key>` as a tag.
 */
import { mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const site = dirname(dirname(fileURLToPath(import.meta.url)));
const repo = dirname(site);
const content = join(site, 'src/content/docs');
const base = '/hata';
const github = 'https://github.com/sliusardev/hata/blob/main/';

const pages = {
    'docs/installing.md': 'start/installation',
    'docs/theme-guide.md': 'themes/guide',
    'docs/decisions.md': 'reference/decisions',
};

for (const file of readdirSync(join(repo, 'docs/specs')).filter((name) => name.endsWith('.md'))) {
    pages[`docs/specs/${file}`] = `reference/${basename(file, '.md')}`;
}

const titles = {
    'docs/installing.md': 'Installing and updating',
    'docs/theme-guide.md': 'A theme step by step',
};

function escapeTags(markdown) {
    let fenced = false;

    return markdown.split('\n').map((line) => {
        if (/^\s*(```|~~~)/.test(line)) {
            fenced = !fenced;

            return line;
        }

        if (fenced) {
            return line;
        }

        return line.split('`').map((part, index) => (index % 2 === 1 ? part : part.replace(/<(?=[A-Za-z/!?])/g, '&lt;'))).join('`');
    }).join('\n');
}

function resolveLink(from, target) {
    const [path, hash = ''] = target.split('#');

    if (path === '' || /^[a-z]+:/i.test(path) || path.startsWith('/')) {
        return target;
    }

    const resolved = join(dirname(from), path).replaceAll('\\', '/');
    const anchor = hash === '' ? '' : `#${hash}`;

    return pages[resolved] !== undefined ? `${base}/${pages[resolved]}/${anchor}` : `${github}${resolved}${anchor}`;
}

rmSync(join(content, 'reference'), { recursive: true, force: true });

for (const [source, slug] of Object.entries(pages)) {
    const text = readFileSync(join(repo, source), 'utf8');
    const heading = text.match(/^# (.+)$/m);
    const title = titles[source] ?? (heading ? heading[1] : slug);
    const body = escapeTags(text.replace(/^# .+\n+/m, ''))
        .replace(/\]\(([^)\s]+)\)/g, (match, target) => `](${resolveLink(source, target)})`);
    const target = join(content, `${slug}.md`);

    mkdirSync(dirname(target), { recursive: true });
    writeFileSync(target, `---\ntitle: ${JSON.stringify(title.replaceAll('`', ''))}\n---\n\n${body}`);
}

console.log(`Synced ${Object.keys(pages).length} documents.`);
