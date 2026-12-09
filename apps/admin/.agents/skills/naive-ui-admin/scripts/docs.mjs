#!/usr/bin/env node

import { spawnSync } from 'node:child_process';
import { mkdir, readFile, stat, writeFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const SITE_ROOT = 'https://www.naiveui.com';
const FULL_URL = `${SITE_ROOT}/zh-CN/llms-full.txt`;
const INDEX_PATH = path.resolve(
	path.dirname(fileURLToPath(import.meta.url)),
	'../references/official-docs.md'
);
const CACHE_DIR = path.join(os.tmpdir(), 'codex-naive-ui-admin-docs');
const FULL_CACHE_PATH = path.join(CACHE_DIR, 'zh-CN-llms-full.txt');
const CACHE_MAX_AGE_MS = 24 * 60 * 60 * 1000;
const FETCH_TIMEOUT_MS = 12_000;

function usage() {
	console.log(`Naive UI documentation helper

Usage:
  node .agents/skills/naive-ui-admin/scripts/docs.mjs list [query]
  node .agents/skills/naive-ui-admin/scripts/docs.mjs get <slug> [--section heading] [--grep text]
  node .agents/skills/naive-ui-admin/scripts/docs.mjs search <text> [--limit 8] [--refresh]

Examples:
  node .agents/skills/naive-ui-admin/scripts/docs.mjs list select
  node .agents/skills/naive-ui-admin/scripts/docs.mjs get data-table --section API
  node .agents/skills/naive-ui-admin/scripts/docs.mjs get form --grep validate
  node .agents/skills/naive-ui-admin/scripts/docs.mjs search "on-update:value" --limit 6

The list command uses the local official index and works offline. get/search fetch
the latest Markdown page or combined document from www.naiveui.com.`);
}

function parseArgs(argv) {
	const positional = [];
	const options = {};

	for (let index = 0; index < argv.length; index += 1) {
		const token = argv[index];
		if (!token.startsWith('--')) {
			positional.push(token);
			continue;
		}

		const key = token.slice(2);
		const next = argv[index + 1];
		if (next && !next.startsWith('--')) {
			options[key] = next;
			index += 1;
		} else {
			options[key] = true;
		}
	}

	return { positional, options };
}

function normalize(value) {
	return String(value ?? '')
		.toLowerCase()
		.replace(/[\s_-]+/g, '')
		.trim();
}

function parseIndex(markdown) {
	const docs = [];
	let section = 'General';

	for (const line of markdown.split(/\r?\n/)) {
		const heading = line.match(/^##\s+(.+)$/);
		if (heading) {
			section = heading[1].trim();
			continue;
		}

		const item = line.match(/^- \[([^\]]+)\]\((https:\/\/www\.naiveui\.com\/[^)\s]+\.md)\)/);
		if (!item) continue;

		const [, title, url] = item;
		const pathname = new URL(url).pathname;
		const slug = decodeURIComponent(pathname).replace(/^\/zh-CN\//, '').replace(/\.md$/, '');
		docs.push({
			section,
			title: title.trim(),
			slug,
			url,
		});
	}

	return docs;
}

function matchScore(doc, query) {
	const normalizedQuery = normalize(query);
	if (!normalizedQuery) return 1;

	const values = [
		normalize(doc.slug),
		normalize(doc.title),
		normalize(doc.slug.split('/').at(-1)),
		normalize(`${doc.section}${doc.title}`),
	];

	if (values[0] === normalizedQuery || values[1] === normalizedQuery) return 100;
	if (values[2] === normalizedQuery) return 90;
	if (values.some((value) => value.startsWith(normalizedQuery))) return 60;
	if (values.some((value) => value.includes(normalizedQuery))) return 40;
	return 0;
}

function resolveDoc(docs, target) {
	const matches = docs
		.map((doc) => ({ doc, score: matchScore(doc, target) }))
		.filter((item) => item.score > 0)
		.sort((left, right) => right.score - left.score);

	if (!matches.length) {
		throw new Error(`No official Naive UI page matched "${target}". Run the list command first.`);
	}

	const bestScore = matches[0].score;
	const best = matches.filter((item) => item.score === bestScore);
	if (best.length > 1) {
		const choices = best
			.slice(0, 8)
			.map((item) => `  ${item.doc.slug} (${item.doc.title})`)
			.join('\n');
		throw new Error(`"${target}" is ambiguous. Choose one of:\n${choices}`);
	}

	return matches[0].doc;
}

async function fetchWithCurl(url) {
	const command = process.platform === 'win32' ? 'curl.exe' : 'curl';
	const args = [
		'--fail',
		'--silent',
		'--show-error',
		'--location',
		'--compressed',
		'--max-time',
		'45',
		url,
	];
	if (process.platform === 'win32') {
		// Some Windows environments cannot reach the certificate revocation service.
		// This skips only revocation lookup; normal certificate validation remains enabled.
		args.splice(1, 0, '--ssl-no-revoke');
	}
	const result = spawnSync(command, args, {
		encoding: 'utf8',
		maxBuffer: 64 * 1024 * 1024,
	});

	if (result.status !== 0 || !result.stdout) {
		const detail = (result.stderr || result.error?.message || 'curl returned no data').trim();
		throw new Error(detail);
	}

	return result.stdout;
}

async function fetchText(url) {
	const controller = new AbortController();
	const timeout = setTimeout(() => controller.abort(), FETCH_TIMEOUT_MS);
	let fetchError;

	try {
		const response = await fetch(url, {
			headers: {
				'User-Agent': 'Codex naive-ui-admin skill',
			},
			signal: controller.signal,
		});
		if (!response.ok) {
			throw new Error(`HTTP ${response.status} ${response.statusText}`);
		}
		return await response.text();
	} catch (error) {
		fetchError = error;
	} finally {
		clearTimeout(timeout);
	}

	try {
		return await fetchWithCurl(url);
	} catch (curlError) {
		throw new Error(
			`Could not fetch ${url}\nfetch: ${fetchError?.message ?? fetchError}\ncurl: ${curlError.message}`
		);
	}
}

function selectSection(markdown, requestedHeading) {
	const normalizedHeading = normalize(requestedHeading);
	const lines = markdown.split(/\r?\n/);
	let start = -1;
	let level = 0;

	for (let index = 0; index < lines.length; index += 1) {
		const heading = lines[index].match(/^(#{1,6})\s+(.+?)\s*#*$/);
		if (!heading) continue;
		if (normalize(heading[2]).includes(normalizedHeading)) {
			start = index;
			level = heading[1].length;
			break;
		}
	}

	if (start === -1) {
		throw new Error(`Section "${requestedHeading}" was not found.`);
	}

	let end = lines.length;
	for (let index = start + 1; index < lines.length; index += 1) {
		const heading = lines[index].match(/^(#{1,6})\s+/);
		if (heading && heading[1].length <= level) {
			end = index;
			break;
		}
	}

	return lines.slice(start, end).join('\n').trimEnd();
}

function grepWithContext(markdown, query, context = 3) {
	const normalizedQuery = normalize(query);
	const lines = markdown.split(/\r?\n/);
	const selected = new Set();

	for (let index = 0; index < lines.length; index += 1) {
		if (!normalize(lines[index]).includes(normalizedQuery)) continue;
		for (
			let contextIndex = Math.max(0, index - context);
			contextIndex <= Math.min(lines.length - 1, index + context);
			contextIndex += 1
		) {
			selected.add(contextIndex);
		}
	}

	if (!selected.size) {
		throw new Error(`No line matched "${query}".`);
	}

	const output = [];
	let previous = -1;
	for (const index of [...selected].sort((left, right) => left - right)) {
		if (previous !== -1 && index !== previous + 1) output.push('...');
		output.push(`${String(index + 1).padStart(5, ' ')} | ${lines[index]}`);
		previous = index;
	}
	return output.join('\n');
}

async function loadDocs() {
	const index = await readFile(INDEX_PATH, 'utf8');
	return parseIndex(index);
}

async function listDocs(docs, query) {
	const matches = query
		? docs
				.map((doc) => ({ doc, score: matchScore(doc, query) }))
				.filter((item) => item.score > 0)
				.sort((left, right) => right.score - left.score)
		: docs.map((doc) => ({ doc, score: 1 }));

	if (!matches.length) {
		throw new Error(`No official page matched "${query}".`);
	}

	let currentSection = '';
	for (const { doc } of matches) {
		if (doc.section !== currentSection) {
			currentSection = doc.section;
			console.log(`\n## ${currentSection}`);
		}
		console.log(`- ${doc.title}: ${doc.slug}`);
	}
}

async function getDoc(docs, target, options) {
	const doc = resolveDoc(docs, target);
	console.log(`SOURCE: ${doc.url}`);
	console.log(`PAGE: ${doc.section} / ${doc.title}\n`);

	let content = await fetchText(doc.url);
	if (typeof options.section === 'string') {
		content = selectSection(content, options.section);
	}
	if (typeof options.grep === 'string') {
		content = grepWithContext(content, options.grep);
	}
	console.log(content.trimEnd());
}

async function getFullDocument(refresh) {
	if (!refresh) {
		try {
			const details = await stat(FULL_CACHE_PATH);
			if (Date.now() - details.mtimeMs < CACHE_MAX_AGE_MS) {
				return {
					content: await readFile(FULL_CACHE_PATH, 'utf8'),
					cacheStatus: 'fresh cache',
				};
			}
		} catch {
			// A missing or unreadable cache is expected on first use.
		}
	}

	const content = await fetchText(FULL_URL);
	await mkdir(CACHE_DIR, { recursive: true });
	await writeFile(FULL_CACHE_PATH, content, 'utf8');
	return { content, cacheStatus: refresh ? 'refreshed' : 'downloaded' };
}

function searchFullDocument(markdown, docs, query, limit) {
	const lines = markdown.split(/\r?\n/);
	const normalizedQuery = normalize(query);
	const results = [];
	let pageTitle = 'Naive UI';
	let section = '';
	let currentDoc;
	let lastMatchIndex = -Infinity;

	for (let index = 0; index < lines.length; index += 1) {
		const h1 = lines[index].match(/^#\s+(.+)$/);
		if (h1) {
			pageTitle = h1[1].trim();
			const normalizedPageTitle = normalize(pageTitle);
			currentDoc =
				docs.find((doc) => normalize(doc.title) === normalizedPageTitle) ??
				docs.find((doc) => normalize(doc.title).includes(normalizedPageTitle));
			section = '';
			continue;
		}

		const heading = lines[index].match(/^#{2,6}\s+(.+)$/);
		if (heading) section = heading[1].trim();
		if (!normalize(lines[index]).includes(normalizedQuery)) continue;
		if (index - lastMatchIndex <= 4) continue;
		lastMatchIndex = index;

		const start = Math.max(0, index - 2);
		const end = Math.min(lines.length - 1, index + 2);
		results.push({
			pageTitle,
			section,
			line: index + 1,
			url: currentDoc?.url,
			snippet: lines
				.slice(start, end + 1)
				.map((line, offset) => `${String(start + offset + 1).padStart(6, ' ')} | ${line}`)
				.join('\n'),
		});

		if (results.length >= limit) break;
	}

	return results;
}

async function searchDocs(docs, query, limit, refresh) {
	const { content, cacheStatus } = await getFullDocument(refresh);
	const results = searchFullDocument(content, docs, query, limit);
	console.log(`SOURCE: ${FULL_URL}`);
	console.log(`CACHE: ${cacheStatus}`);
	console.log(`QUERY: ${query}\n`);

	if (!results.length) {
		throw new Error(`No official documentation line matched "${query}".`);
	}

	results.forEach((result, index) => {
		console.log(
			`[${index + 1}] ${result.pageTitle}${result.section ? ` > ${result.section}` : ''} @ line ${result.line}`
		);
		if (result.url) console.log(result.url);
		console.log(result.snippet);
		if (index !== results.length - 1) console.log('');
	});
}

async function main() {
	const { positional, options } = parseArgs(process.argv.slice(2));
	const command = positional.shift();

	if (!command || command === 'help' || options.help) {
		usage();
		return;
	}

	const docs = await loadDocs();

	if (command === 'list') {
		await listDocs(docs, positional.join(' ').trim());
		return;
	}

	if (command === 'get') {
		if (!positional.length) throw new Error('get requires a page slug or title.');
		await getDoc(docs, positional.join(' ').trim(), options);
		return;
	}

	if (command === 'search') {
		const query = positional.join(' ').trim();
		if (!query) throw new Error('search requires text.');
		const parsedLimit = Number(options.limit ?? 8);
		const limit = Number.isFinite(parsedLimit)
			? Math.max(1, Math.min(30, Math.floor(parsedLimit)))
			: 8;
		await searchDocs(docs, query, limit, Boolean(options.refresh));
		return;
	}

	throw new Error(`Unknown command "${command}". Run with --help for usage.`);
}

main().catch((error) => {
	console.error(`Error: ${error.message}`);
	process.exitCode = 1;
});
