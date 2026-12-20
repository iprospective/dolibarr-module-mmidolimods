<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    scripts/build-index.php
 * \ingroup mmidolimods
 * \brief   Builds a repository of modules (DoliMods index + zips) from module folders under git: one
 *          release per version tag, and a « dev » channel on the current branch. Publish the output folder
 *          on any web server: its index.json is the URL of the repository.
 *
 *   php scripts/build-index.php --out=/var/www/repo --base-url=https://repo.example.org [--name="My modules"] \
 *       [--tags=5] [--git-url|--git-local] /path/to/module1 /path/to/module2 …
 *
 * --git-url publishes the https URL of the remote « origin » (an ssh URL is not published: the web server of
 * the instances could not use it); --git-local publishes the folder itself, for instances on this machine;
 * --git-remote=NAME describes that remote as it is (fetched first): its https URL, its default branch as the
 * « dev » channel, its tags as the releases — what an instance will find when it fetches from it;
 * --alias=gitlab-mmi=https://gitlab.example.org/ translates a remote written with an ssh alias (gitlab-mmi:path).
 *
 * Nothing of the modules is run: their descriptor is read as text. Needs git.
 */
if (PHP_SAPI !== 'cli') {
	exit(1);
}
$opts = getopt('', array('out:', 'base-url:', 'name::', 'tags::', 'git-url', 'git-local', 'git-remote:', 'alias:', 'help'), $rest);
$dirs = array_slice($argv, $rest);
if (isset($opts['help']) || empty($opts['out']) || empty($opts['base-url']) || empty($dirs)) {
	fwrite(STDERR, "usage: php build-index.php --out=DIR --base-url=URL [--name=NAME] [--tags=N] [--git-url|--git-local|--git-remote=NAME] [--alias=ALIAS=URL]… MODULE_DIR…\n");
	exit(2);
}
$out = rtrim($opts['out'], '/');
$base = rtrim($opts['base-url'], '/');
$maxTags = isset($opts['tags']) ? max(0, (int) $opts['tags']) : 5;
$aliases = array();
foreach ((array) (isset($opts['alias']) ? $opts['alias'] : array()) as $a) {
	if (preg_match('#^([A-Za-z0-9._-]+)=(https://\S+)$#', $a, $m)) {
		$aliases[$m[1]] = rtrim($m[2], '/').'/';
	}
}
@mkdir($out, 0775, true);

/**
 * @param string[] $args git arguments
 * @return array{0: int, 1: string}
 */
function git($dir, array $args)
{
	$cmd = 'git -C '.escapeshellarg($dir).' -c safe.directory='.escapeshellarg($dir);
	foreach ($args as $a) {
		$cmd .= ' '.escapeshellarg($a);
	}
	exec($cmd.' 2>/dev/null', $lines, $code);

	return array($code, implode("\n", $lines));
}

/**
 * The https URL of a remote given as ssh (git@host:path) or https, without credentials.
 *
 * @return string|null
 */
function httpsUrl($remote)
{
	global $aliases;
	$remote = trim((string) $remote);
	if (preg_match('#^([A-Za-z0-9._-]+):(?!//)(.+)$#', $remote, $m) && isset($aliases[$m[1]])) {
		return $aliases[$m[1]].ltrim($m[2], '/');
	}
	if (preg_match('#^git@([^:]+):(.+)$#', $remote, $m)) {
		return 'https://'.$m[1].'/'.$m[2];
	}
	if (preg_match('#^ssh://git@([^/:]+)(?::\d+)?/(.+)$#', $remote, $m)) {
		return 'https://'.$m[1].'/'.$m[2];
	}

	return preg_match('#^https://#', $remote) ? preg_replace('#^(https://)[^/@]+@#', '$1', $remote) : null;
}

/**
 * What a descriptor declares, read as text.
 *
 * @return array|null
 */
function describe($php)
{
	if (!preg_match('/class\s+(mod[A-Za-z0-9_]+)\s+extends\s+DolibarrModules/', $php, $m)) {
		return null;
	}
	$d = array('class' => $m[1], 'name' => strtolower(substr($m[1], 3)), 'numero' => null, 'version' => null, 'editor' => null, 'dolibarr' => null, 'php' => null);
	if (preg_match('/\$this->numero\s*=\s*[\'"]?(\d+)/', $php, $m)) {
		$d['numero'] = (int) $m[1];
	}
	if (preg_match('/\$this->version\s*=\s*[\'"]([^\'"]+)[\'"]/', $php, $m)) {
		$d['version'] = $m[1];
	}
	if (preg_match('/\$this->editor_name\s*=\s*[\'"]([^\'"]+)[\'"]/', $php, $m)) {
		$d['editor'] = $m[1];
	}
	if (preg_match('/\$this->need_dolibarr_version\s*=\s*(?:array\(|\[)\s*(\d+)\s*(?:,\s*(\d+))?/', $php, $m)) {
		$d['dolibarr'] = $m[1].'.'.(isset($m[2]) ? $m[2] : '0');
	}
	if (preg_match('/\$this->phpmin\s*=\s*(?:array\(|\[)\s*(\d+)\s*(?:,\s*(\d+))?/', $php, $m)) {
		$d['php'] = $m[1].'.'.(isset($m[2]) ? $m[2] : '0');
	}

	return $d;
}

/**
 * The descriptor of the module at a ref.
 *
 * @return array{0: string, 1: array}|null path and what it declares
 */
function descriptorAt($dir, $ref)
{
	list($code, $files) = git($dir, array('ls-tree', '--name-only', $ref, 'core/modules/'));
	if (0 !== $code) {
		return null;
	}
	foreach (explode("\n", $files) as $path) {
		if (preg_match('#^core/modules/mod[A-Za-z0-9_]+\.class\.php$#', $path)) {
			list($c, $php) = git($dir, array('show', $ref.':'.$path));
			if (0 === $c && null !== ($d = describe($php))) {
				return array($path, $d);
			}
		}
	}

	return null;
}

/**
 * A zip of the module at a ref, under a folder named after the module.
 *
 * @return array{url: string, sha256: string, size: int}|null
 */
function archive($dir, $ref, $name, $file, $out, $base)
{
	@mkdir($out.'/'.$name, 0775, true);
	$path = $out.'/'.$name.'/'.$file;
	list($code) = git($dir, array('archive', '--format=zip', '--prefix='.$name.'/', '-o', $path, $ref));
	if (0 !== $code || !is_file($path)) {
		return null;
	}

	return array('url' => $base.'/'.rawurlencode($name).'/'.rawurlencode($file), 'sha256' => hash_file('sha256', $path), 'size' => filesize($path));
}

$modules = array();
foreach ($dirs as $dir) {
	$dir = rtrim($dir, '/');
	list($code, $head) = git($dir, array('rev-parse', 'HEAD'));
	if (0 !== $code) {
		fwrite(STDERR, "skip $dir: not a git repository\n");
		continue;
	}
	// what is described: the current branch, or the default branch of a remote as it is now
	$devRef = 'HEAD';
	$devBranch = null;
	$gitUrl = null;
	if (isset($opts['git-remote'])) {
		$rname = $opts['git-remote'];
		list($c, $remote) = git($dir, array('remote', 'get-url', $rname));
		if (0 !== $c || null === ($gitUrl = httpsUrl($remote))) {
			fwrite(STDERR, "skip $dir: no usable remote $rname\n");
			continue;
		}
		list(, $sym) = git($dir, array('ls-remote', '--symref', $rname, 'HEAD'));
		if (!preg_match('#^ref: refs/heads/(\S+)\s+HEAD#m', $sym, $m)) {
			fwrite(STDERR, "skip $dir: remote $rname unreadable\n");
			continue;
		}
		$devBranch = $m[1];
		// into a ref of our own: the fetch refspec of the remote may put its branches anywhere
		$devRef = 'refs/dolimods/'.$rname.'/'.$devBranch;
		list($c) = git($dir, array('fetch', '--quiet', '--tags', $rname, '+refs/heads/'.$devBranch.':'.$devRef));
		if (0 !== $c) {
			fwrite(STDERR, "skip $dir: fetch of $rname failed\n");
			continue;
		}
		list(, $head) = git($dir, array('rev-parse', $devRef));
	}
	$current = descriptorAt($dir, $devRef);
	if (null === $current) {
		fwrite(STDERR, "skip $dir: no descriptor\n");
		continue;
	}
	$d = $current[1];
	$name = $d['name'];
	$entry = array('name' => $name, 'class' => $d['class'], 'numero' => $d['numero'], 'label' => substr($d['class'], 3));
	if (null !== $d['editor']) {
		$entry['editor'] = array('name' => $d['editor']);
	}
	if (null !== $d['dolibarr']) {
		$entry['dolibarr'] = array('min' => $d['dolibarr']);
	}
	if (null !== $d['php']) {
		$entry['php'] = array('min' => $d['php']);
	}
	if (null !== $gitUrl) {
		$entry['git'] = array('url' => $gitUrl);
	} elseif (isset($opts['git-local'])) {
		$entry['git'] = array('url' => realpath($dir));
	} elseif (isset($opts['git-url'])) {
		list(, $remote) = git($dir, array('remote', 'get-url', 'origin'));
		if (preg_match('#^https://#', $remote)) {
			$entry['git'] = array('url' => preg_replace('#^(https://)[^/@]+@#', '$1', $remote));
		}
	}
	// releases: the version tags, the most recent first
	list(, $tags) = git($dir, array('tag', '--list', '--sort=-version:refname'));
	$releases = array();
	foreach (array_filter(explode("\n", $tags)) as $tag) {
		if (count($releases) >= $maxTags || !preg_match('/^v?\d+(\.\d+){0,3}([.-][A-Za-z0-9]+)?$/', $tag)) {
			continue;
		}
		$at = descriptorAt($dir, $tag);
		$version = null !== $at && null !== $at[1]['version'] ? $at[1]['version'] : ltrim($tag, 'v');
		$zip = archive($dir, $tag, $name, $name.'-'.$version.'.zip', $out, $base);
		if (null === $zip) {
			continue;
		}
		list(, $date) = git($dir, array('log', '-1', '--format=%cs', $tag));
		$r = array('version' => $version, 'ref' => $tag, 'date' => $date, 'zip' => $zip);
		if (null !== $at && null !== $at[1]['dolibarr']) {
			$r['dolibarr'] = array('min' => $at[1]['dolibarr']);
		}
		$releases[] = $r;
	}
	if ($releases) {
		$entry['releases'] = $releases;
	}
	// dev: the current branch, or the default branch of the remote
	if (null !== $devBranch) {
		$branch = $devBranch;
	} else {
		list(, $branch) = git($dir, array('rev-parse', '--abbrev-ref', 'HEAD'));
	}
	$short = substr($head, 0, 8);
	$zip = archive($dir, $head, $name, $name.'-dev-'.$short.'.zip', $out, $base);
	if (null !== $zip) {
		$entry['channels'] = array('dev' => array('ref' => 'HEAD' === $branch ? $head : $branch, 'commit' => $head, 'version' => (string) $d['version'], 'zip' => $zip));
	}
	$entry['default_channel'] = $releases ? 'stable' : 'dev';
	$modules[] = $entry;
	fwrite(STDERR, sprintf("%-24s %-8s %d version(s), dev %s\n", $name, (string) $d['version'], count($releases), $short));
}
$index = array('dolimods' => 1, 'name' => isset($opts['name']) ? $opts['name'] : 'Modules', 'generated_at' => date('c'), 'modules' => $modules);
file_put_contents($out.'/index.json', json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
fwrite(STDERR, count($modules)." module(s) → $out/index.json\n");
