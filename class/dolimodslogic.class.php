<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/dolimodslogic.class.php
 * \ingroup mmidolimods
 * \brief   The logic of MMI DoliMods that needs nothing of Dolibarr: reading an index (docs/repository-format.md),
 *          comparing versions, choosing the version to install, reading git metadata on disk, matching an
 *          installed module with the modules of the indexes. Unit tested by test/unit/logic_test.php.
 */
class DoliModsLogic
{
	/** Highest version of the index format understood */
	const FORMAT = 1;

	/**
	 * Reads and checks an index.
	 *
	 * @param string $json Content returned by the repository
	 * @return array{name: string, modules: array<string, array>, generated_at: ?string} modules by name
	 * @throws InvalidArgumentException when it is not an index this module understands
	 */
	public static function parseIndex($json)
	{
		$data = json_decode((string) $json, true);
		if (!is_array($data) || !isset($data['modules']) || !is_array($data['modules'])) {
			throw new InvalidArgumentException('not a DoliMods index (no "modules" list)');
		}
		$format = isset($data['dolimods']) ? (int) $data['dolimods'] : 1;
		if ($format > self::FORMAT) {
			throw new InvalidArgumentException('index format '.$format.' is newer than this module understands ('.self::FORMAT.')');
		}
		$modules = array();
		foreach ($data['modules'] as $m) {
			if (!is_array($m) || empty($m['name']) || !preg_match('/^[a-z0-9_]{1,64}$/', strtolower((string) $m['name']))) {
				continue; // a module without a usable name is skipped, never guessed
			}
			$name = strtolower((string) $m['name']);
			$releases = array();
			foreach ((isset($m['releases']) && is_array($m['releases']) ? $m['releases'] : array()) as $r) {
				if (is_array($r) && isset($r['version']) && '' !== (string) $r['version']) {
					$releases[] = self::normalizeVersionEntry($r);
				}
			}
			usort($releases, function ($a, $b) {
				return self::compareVersions($b['version'], $a['version']);
			});
			$channels = array();
			foreach ((isset($m['channels']) && is_array($m['channels']) ? $m['channels'] : array()) as $cname => $c) {
				if (is_array($c) && preg_match('/^[a-z0-9_-]{1,32}$/i', (string) $cname)) {
					$channels[strtolower((string) $cname)] = self::normalizeVersionEntry($c);
				}
			}
			$modules[$name] = array(
				'name' => $name,
				'class' => isset($m['class']) ? (string) $m['class'] : null,
				'numero' => isset($m['numero']) && is_numeric($m['numero']) ? (int) $m['numero'] : null,
				'label' => isset($m['label']) ? (string) $m['label'] : $name,
				'description' => isset($m['description']) ? (string) $m['description'] : '',
				'editor' => isset($m['editor']['name']) ? (string) $m['editor']['name'] : '',
				'license' => isset($m['license']) ? (string) $m['license'] : '',
				'homepage' => isset($m['homepage']) ? (string) $m['homepage'] : '',
				'dolibarr' => self::range(isset($m['dolibarr']) ? $m['dolibarr'] : null),
				'php' => self::range(isset($m['php']) ? $m['php'] : null),
				'git' => isset($m['git']['url']) ? (string) $m['git']['url'] : null,
				'features' => self::features(isset($m['features']) ? $m['features'] : array()),
				'depends' => self::links(isset($m['depends']) ? $m['depends'] : array()),
				'conflicts' => self::links(isset($m['conflicts']) ? $m['conflicts'] : array()),
				'domains' => self::domains(isset($m['domains']) ? $m['domains'] : array()),
				'category' => isset($m['category']) ? (string) $m['category'] : '',
				// popularity (stars and forks of its repository, members' ratings) and quality score (0-100) of the catalogue
				'stars' => isset($m['popularity']['stars']) ? max(0, (int) $m['popularity']['stars']) : 0,
				'forks' => isset($m['popularity']['forks']) ? max(0, (int) $m['popularity']['forks']) : 0,
				'rating' => isset($m['popularity']['rating']['average'], $m['popularity']['rating']['count']) && (int) $m['popularity']['rating']['count'] > 0
					? array('average' => min(5.0, max(0.0, (float) $m['popularity']['rating']['average'])), 'count' => (int) $m['popularity']['rating']['count']) : null,
				'quality' => isset($m['quality']['score']) && is_numeric($m['quality']['score']) ? min(100, max(0, (int) $m['quality']['score'])) : null,
				'quality_url' => isset($m['quality']['url']) && preg_match('#^https?://#i', (string) $m['quality']['url']) ? (string) $m['quality']['url'] : '',
				'releases' => $releases,
				'channels' => $channels,
				'default_channel' => isset($m['default_channel']) ? strtolower((string) $m['default_channel']) : 'stable',
			);
		}

		return array('name' => isset($data['name']) ? (string) $data['name'] : '', 'modules' => $modules, 'generated_at' => isset($data['generated_at']) ? (string) $data['generated_at'] : null);
	}

	/**
	 * The features of a module: strings, or {ref, fr, en} / {label}.
	 *
	 * @param mixed $list Features of the index
	 * @return list<array{label: string, en: ?string}>
	 */
	private static function features($list)
	{
		$out = array();
		foreach (is_array($list) ? $list : array() as $f) {
			if (is_string($f) && '' !== trim($f)) {
				$out[] = array('label' => trim($f), 'en' => null);
			} elseif (is_array($f)) {
				$label = isset($f['fr']) ? $f['fr'] : (isset($f['label']) ? $f['label'] : (isset($f['en']) ? $f['en'] : ''));
				if ('' !== trim((string) $label)) {
					$out[] = array('label' => trim((string) $label), 'en' => isset($f['en']) ? (string) $f['en'] : null);
				}
			}
			if (count($out) >= 60) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Dependencies or conflicts: names, or {name, core}.
	 *
	 * @param mixed $list From the index
	 * @return list<array{name: string, core: bool}>
	 */
	private static function links($list)
	{
		$out = array();
		foreach (is_array($list) ? $list : array() as $d) {
			$name = strtolower(is_array($d) ? (string) (isset($d['name']) ? $d['name'] : '') : (string) $d);
			if (preg_match('/^[a-z0-9_]{1,64}$/', $name)) {
				$out[$name] = array('name' => $name, 'core' => is_array($d) && !empty($d['core']));
			}
		}

		return array_values($out);
	}

	/**
	 * @param mixed $list From the index: {code, label}
	 * @return list<array{code: string, label: string}>
	 */
	private static function domains($list)
	{
		$out = array();
		foreach (is_array($list) ? $list : array() as $d) {
			if (is_array($d) && isset($d['code']) && preg_match('/^[a-z0-9_-]{1,40}$/', (string) $d['code'])) {
				$out[] = array('code' => (string) $d['code'], 'label' => isset($d['label']) ? (string) $d['label'] : (string) $d['code']);
			}
		}

		return $out;
	}

	/**
	 * The modules of the indexes matching a search, the most relevant first.
	 *
	 * @param array  $indexes  repository id => parsed index
	 * @param array  $criteria q (words), repository (id), domain (code), editor (text), compatible (bool), stable (bool), quality (minimum score), license (free|unknown), sort (relevance|name|editor|stars|quality)
	 * @param string $dolibarr DOL_VERSION
	 * @param string $php      PHP_VERSION
	 * @return list<array{repository: int, module: array, target: ?array, score: int}>
	 */
	public static function search(array $indexes, array $criteria, $dolibarr, $php)
	{
		$q = isset($criteria['q']) ? (string) $criteria['q'] : '';
		$words = preg_split('/[\s,;]+/u', self::fold($q), -1, PREG_SPLIT_NO_EMPTY);
		$out = array();
		$seen = array();
		foreach ($indexes as $repoId => $index) {
			if (!empty($criteria['repository']) && (int) $criteria['repository'] !== (int) $repoId) {
				continue;
			}
			foreach ($index['modules'] as $name => $m) {
				if (isset($seen[$name])) {
					continue; // the first repository (by position) that has it
				}
				if (!self::matches($m, $q)) {
					continue;
				}
				if (!empty($criteria['domain']) && !in_array($criteria['domain'], array_column($m['domains'], 'code'), true)) {
					continue;
				}
				if (!empty($criteria['editor']) && self::fold(trim($m['editor'])) !== self::fold(trim($criteria['editor'])) && false === strpos(self::fold($m['editor']), self::fold($criteria['editor']))) {
					continue;
				}
				$target = self::defaultTarget($m, $dolibarr, $php);
				if (!empty($criteria['compatible']) && (null === $target || !$target['compatible'])) {
					continue;
				}
				if (!empty($criteria['stable']) && empty($m['releases'])) {
					continue;
				}
				if (!empty($criteria['license']) && ('unknown' === $criteria['license'] ? '' !== $m['license'] : !self::isFreeLicense($m['license']))) {
					continue;
				}
				if (!empty($criteria['quality']) && (null === $m['quality'] || $m['quality'] < (int) $criteria['quality'])) {
					continue;
				}
				// relevance: a word in the name or label weighs 3, in a feature 2, elsewhere 1
				$score = 0;
				$head = self::fold($m['name'].' '.$m['label']);
				$feat = self::fold(implode(' ', array_column($m['features'], 'label')).' '.implode(' ', array_filter(array_column($m['features'], 'en'))));
				foreach ($words as $w) {
					$score += false !== strpos($head, $w) ? 3 : (false !== strpos($feat, $w) ? 2 : 1);
				}
				$seen[$name] = true;
				$out[] = array('repository' => (int) $repoId, 'module' => $m, 'target' => $target, 'score' => $score);
			}
		}
		$sort = isset($criteria['sort']) ? $criteria['sort'] : 'relevance';
		usort($out, function ($a, $b) use ($sort) {
			if ('editor' === $sort) {
				return array(self::fold($a['module']['editor']), $a['module']['name']) <=> array(self::fold($b['module']['editor']), $b['module']['name']);
			}
			if ('name' === $sort) {
				return strcmp(self::fold($a['module']['label']), self::fold($b['module']['label']));
			}
			if ('stars' === $sort) {
				return array($b['module']['stars'], (int) $b['module']['quality']) <=> array($a['module']['stars'], (int) $a['module']['quality']) ?: strcmp($a['module']['name'], $b['module']['name']);
			}
			if ('quality' === $sort) {
				return array((int) $b['module']['quality'], $b['module']['stars']) <=> array((int) $a['module']['quality'], $a['module']['stars']) ?: strcmp($a['module']['name'], $b['module']['name']);
			}

			// relevance, then quality and popularity
			return array($b['score'], (int) $b['module']['quality'], $b['module']['stars']) <=> array($a['score'], (int) $a['module']['quality'], $a['module']['stars']) ?: strcmp($a['module']['name'], $b['module']['name']);
		});

		return $out;
	}

	/**
	 * A free license (OSI) by its SPDX identifier: GPL, AGPL, LGPL, MIT, BSD, MPL, Apache.
	 *
	 * @param string $license SPDX identifier
	 * @return bool
	 */
	public static function isFreeLicense($license)
	{
		return (bool) preg_match('/^(A?GPL|LGPL|MIT|BSD|MPL|Apache)\b/i', trim((string) $license));
	}

	/**
	 * What installing a module takes: the modules it depends on that are not there, found in the
	 * repositories and installed first (their own dependencies before them), the modules of the core to
	 * activate, what cannot be found, the conflicts with what is installed.
	 *
	 * @param string   $name      Module to install
	 * @param int      $repoId    Its repository
	 * @param array    $indexes   repository id => parsed index (the first ones first)
	 * @param array    $installed name => true for the modules there
	 * @param callable $isCore    function (string $name): bool — a module of the core of this Dolibarr
	 * @param string   $dolibarr  DOL_VERSION
	 * @param string   $php       PHP_VERSION
	 * @return array{install: list<array{name: string, repository: int, module: array, target: array}>, core: list<string>, missing: list<string>, conflicts: list<string>, incompatible: list<string>, ok: bool}
	 */
	public static function plan($name, $repoId, array $indexes, array $installed, $isCore, $dolibarr, $php)
	{
		$plan = array('install' => array(), 'core' => array(), 'missing' => array(), 'conflicts' => array(), 'incompatible' => array());
		$visiting = array();
		$done = array();
		$find = function ($n, $preferred) use ($indexes) {
			if (null !== $preferred && isset($indexes[$preferred]['modules'][$n])) {
				return array($preferred, $indexes[$preferred]['modules'][$n]);
			}
			foreach ($indexes as $id => $index) {
				if (isset($index['modules'][$n])) {
					return array($id, $index['modules'][$n]);
				}
			}

			return null;
		};
		$visit = function ($n, $preferred, $depth) use (&$visit, &$plan, &$visiting, &$done, $find, $installed, $isCore, $dolibarr, $php) {
			if (isset($done[$n]) || isset($visiting[$n]) || $depth > 10) {
				return; // already planned, or a loop
			}
			$visiting[$n] = true;
			$found = $find($n, $preferred);
			if (null === $found) {
				$plan['missing'][] = $n;
				unset($visiting[$n]);

				return;
			}
			list($id, $m) = $found;
			foreach ($m['depends'] as $d) {
				if (isset($installed[$d['name']]) || isset($done[$d['name']])) {
					continue;
				}
				if ($d['core'] || call_user_func($isCore, $d['name'])) {
					if (!in_array($d['name'], $plan['core'], true)) {
						$plan['core'][] = $d['name'];
					}
					continue;
				}
				$visit($d['name'], $id, $depth + 1);
			}
			foreach ($m['conflicts'] as $c) {
				if (isset($installed[$c['name']])) {
					$plan['conflicts'][] = $n.' ↔ '.$c['name'];
				}
			}
			$target = self::defaultTarget($m, $dolibarr, $php);
			if (null === $target) {
				$plan['missing'][] = $n;
			} elseif (!$target['compatible']) {
				// a version that does not declare this Dolibarr (or PHP) is never installed
				$plan['incompatible'][] = $n.' ('.self::compatLabel($target, $m).')';
			} else {
				$plan['install'][] = array('name' => $n, 'repository' => (int) $id, 'module' => $m, 'target' => $target);
			}
			$done[$n] = true;
			unset($visiting[$n]);
		};
		$visit(strtolower($name), $repoId, 0);
		$plan['ok'] = empty($plan['missing']) && empty($plan['conflicts']) && empty($plan['incompatible']);

		return $plan;
	}

	/**
	 * Lower case without accents, for comparing words.
	 *
	 * @param string $s Text
	 * @return string
	 */
	public static function fold($s)
	{
		$s = mb_strtolower((string) $s, 'UTF-8');
		if (function_exists('transliterator_transliterate')) {
			$t = transliterator_transliterate('Any-Latin; Latin-ASCII', $s);
			if (false !== $t) {
				return $t;
			}
		}

		return strtr($s, array('à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae'));
	}

	/**
	 * Whether a module of an index matches a search: every word of it is in its name, label, description,
	 * editor or features (accents and case ignored).
	 *
	 * @param array  $module Module of the index
	 * @param string $query  Words
	 * @return bool
	 */
	public static function matches(array $module, $query)
	{
		$words = preg_split('/[\s,;]+/u', self::fold($query), -1, PREG_SPLIT_NO_EMPTY);
		if (empty($words)) {
			return true;
		}
		$parts = array($module['name'], $module['label'], $module['description'], $module['editor']);
		foreach (isset($module['features']) ? $module['features'] : array() as $f) {
			$parts[] = $f['label'];
			$parts[] = (string) $f['en'];
		}
		$hay = self::fold(implode(' ', $parts));
		foreach ($words as $w) {
			if (false === strpos($hay, $w)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array $r A release or a channel
	 * @return array
	 */
	private static function normalizeVersionEntry(array $r)
	{
		$zip = null;
		if (isset($r['zip']['url']) && preg_match('#^https?://#i', (string) $r['zip']['url'])) {
			$sha = isset($r['zip']['sha256']) ? strtolower((string) $r['zip']['sha256']) : '';
			$zip = array('url' => (string) $r['zip']['url'], 'sha256' => preg_match('/^[a-f0-9]{64}$/', $sha) ? $sha : null, 'size' => isset($r['zip']['size']) ? (int) $r['zip']['size'] : null);
		}

		return array(
			'version' => isset($r['version']) ? (string) $r['version'] : null,
			'ref' => isset($r['ref']) ? (string) $r['ref'] : null,
			'commit' => isset($r['commit']) && preg_match('/^[a-f0-9]{7,40}$/i', (string) $r['commit']) ? strtolower((string) $r['commit']) : null,
			'zip' => $zip,
			'dolibarr' => self::range(isset($r['dolibarr']) ? $r['dolibarr'] : null),
			'php' => self::range(isset($r['php']) ? $r['php'] : null),
			'date' => isset($r['date']) ? (string) $r['date'] : null,
			'notes' => isset($r['notes']) ? (string) $r['notes'] : '',
		);
	}

	/**
	 * @param mixed $r {"min": "19.0", "max": "24.99"}
	 * @return array{min: ?string, max: ?string}
	 */
	private static function range($r)
	{
		return array(
			'min' => is_array($r) && isset($r['min']) && '' !== (string) $r['min'] ? (string) $r['min'] : null,
			'max' => is_array($r) && isset($r['max']) && '' !== (string) $r['max'] ? (string) $r['max'] : null,
		);
	}

	/**
	 * Compares two versions of a module (« 1.10 » > « 1.9 », « 2.0-dev » < « 2.0 », « v1.2 » = « 1.2 »).
	 *
	 * @param string $a Version
	 * @param string $b Version
	 * @return int <0, 0, >0
	 */
	public static function compareVersions($a, $b)
	{
		$norm = function ($v) {
			$v = strtolower(trim((string) $v));
			$v = preg_replace('/^v(?=\d)/', '', $v);

			return str_replace(array('_', '+'), array('.', '.'), $v);
		};

		return version_compare($norm($a), $norm($b));
	}

	/**
	 * The version to install when nothing is chosen: the default of the module, else a channel when it
	 * publishes no stable version.
	 *
	 * @param array  $module   Module of the index
	 * @param string $dolibarr DOL_VERSION
	 * @param string $php      PHP_VERSION
	 * @return array|null
	 */
	public static function defaultTarget(array $module, $dolibarr, $php)
	{
		$t = self::target($module, '', $dolibarr, $php);
		if (null === $t && empty($module['releases']) && !empty($module['channels'])) {
			$names = array_keys($module['channels']);
			$t = self::target($module, 'channel:'.(isset($module['channels']['dev']) ? 'dev' : $names[0]), $dolibarr, $php);
		}
		// no compatible release: the highest one, marked incompatible — to say so, never to install it
		if (null === $t && !empty($module['releases']) && 'stable' === $module['default_channel']) {
			$t = $module['releases'][0] + array('kind' => 'release', 'compatible' => false);
		}

		return $t;
	}

	/**
	 * The versions of Dolibarr a version declares (its own bounds, else those of the module): « 16 – 24 »,
	 * « ≥ 19 », « ≤ 24 », '' when it says nothing.
	 *
	 * @param array|null $entry  Release or channel
	 * @param array      $module Module of the index
	 * @return string
	 */
	public static function compatLabel($entry, array $module)
	{
		$min = (null !== $entry ? ($entry['dolibarr']['min'] ?? null) : null) ?? $module['dolibarr']['min'];
		$max = (null !== $entry ? ($entry['dolibarr']['max'] ?? null) : null) ?? $module['dolibarr']['max'];
		$short = function ($v) {
			return null === $v ? null : preg_replace('/\.0+$|\.99$/', '', (string) $v);
		};
		$min = $short($min);
		$max = $short($max);
		if (null !== $min && null !== $max) {
			return $min === $max ? $min : $min.' – '.$max;
		}

		return null !== $min ? '≥ '.$min : (null !== $max ? '≤ '.$max : '');
	}

	/**
	 * Whether a version entry suits this Dolibarr and this PHP (each bound is optional; the bounds of the
	 * version win over those of the module).
	 *
	 * @param array  $entry      Release or channel
	 * @param array  $module     Module of the index
	 * @param string $dolibarr   Version of Dolibarr (DOL_VERSION)
	 * @param string $php        Version of PHP (PHP_VERSION)
	 * @return bool
	 */
	public static function isCompatible(array $entry, array $module, $dolibarr, $php)
	{
		foreach (array('dolibarr' => $dolibarr, 'php' => $php) as $what => $current) {
			$min = $entry[$what]['min'] ?? $module[$what]['min'] ?? null;
			$max = $entry[$what]['max'] ?? $module[$what]['max'] ?? null;
			if (null !== $min && self::compareVersions($current, $min) < 0) {
				return false;
			}
			// « 24 » or « 24.99 » as a maximum means « any 24.x »
			if (null !== $max && self::compareVersions(self::major($current), $max) > 0 && self::compareVersions($current, $max) > 0) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param string $v Version
	 * @return string its major part
	 */
	private static function major($v)
	{
		return (string) (int) $v;
	}

	/**
	 * The version to install for a module of an index, given what the module follows.
	 *
	 * @param array  $module   Module of the index
	 * @param string $track    'stable', 'channel:<name>' or 'ref:<ref>' ('' = the default of the module)
	 * @param string $dolibarr DOL_VERSION
	 * @param string $php      PHP_VERSION
	 * @return array|null      {version, ref, commit, zip, kind: release|channel|ref, compatible: bool} or null
	 */
	public static function target(array $module, $track, $dolibarr, $php)
	{
		$track = (string) $track;
		if ('' === $track) {
			$track = 'stable' === $module['default_channel'] ? 'stable' : 'channel:'.$module['default_channel'];
		}
		if (0 === strpos($track, 'ref:')) {
			$ref = substr($track, 4);
			foreach ($module['releases'] as $r) {
				if ($r['ref'] === $ref || $r['version'] === $ref) {
					return $r + array('kind' => 'release', 'compatible' => self::isCompatible($r, $module, $dolibarr, $php));
				}
			}

			return null === $module['git'] ? null : array('version' => null, 'ref' => $ref, 'commit' => null, 'zip' => null, 'dolibarr' => array('min' => null, 'max' => null), 'php' => array('min' => null, 'max' => null), 'date' => null, 'notes' => '', 'kind' => 'ref', 'compatible' => true);
		}
		if (0 === strpos($track, 'channel:')) {
			$name = substr($track, 8);
			if (!isset($module['channels'][$name])) {
				return null;
			}
			$c = $module['channels'][$name];

			return $c + array('kind' => 'channel', 'compatible' => self::isCompatible($c, $module, $dolibarr, $php));
		}
		// stable: the highest compatible release
		foreach ($module['releases'] as $r) {
			if (self::isCompatible($r, $module, $dolibarr, $php)) {
				return $r + array('kind' => 'release', 'compatible' => true);
			}
		}

		return null;
	}

	/**
	 * What git says of a module directory, read on disk without running git: a repository (.git directory),
	 * a submodule or a worktree (.git file pointing elsewhere), its remote « origin », its HEAD.
	 *
	 * @param string $dir Directory of the module
	 * @return array{kind: string, remote: ?string, branch: ?string, commit: ?string, tag: ?string}|null null when not under git
	 */
	public static function gitInfo($dir)
	{
		$dotgit = rtrim($dir, '/').'/.git';
		if (is_dir($dotgit)) {
			$gitdir = $dotgit;
			$kind = 'repository';
		} elseif (is_file($dotgit) && preg_match('/^gitdir:\s*(.+)$/m', (string) file_get_contents($dotgit), $m)) {
			$gitdir = trim($m[1]);
			if ('/' !== $gitdir[0]) {
				$gitdir = rtrim($dir, '/').'/'.$gitdir;
			}
			$kind = false !== strpos($gitdir, '/modules/') ? 'submodule' : 'worktree';
		} else {
			return null;
		}
		$info = array('kind' => $kind, 'remote' => null, 'branch' => null, 'commit' => null, 'tag' => null);
		// a worktree keeps its config in the common directory
		$common = is_file($gitdir.'/commondir') ? rtrim($gitdir, '/').'/'.trim((string) file_get_contents($gitdir.'/commondir')) : $gitdir;
		if (is_file($common.'/config') && preg_match('/\[remote "origin"\][^\[]*?url\s*=\s*(\S+)/s', (string) file_get_contents($common.'/config'), $m)) {
			$info['remote'] = self::stripCredentials($m[1]);
		}
		$head = is_file($gitdir.'/HEAD') ? trim((string) file_get_contents($gitdir.'/HEAD')) : '';
		if (0 === strpos($head, 'ref: ')) {
			$ref = substr($head, 5);
			$info['branch'] = preg_replace('#^refs/heads/#', '', $ref);
			$info['commit'] = self::resolveRef($gitdir, $common, $ref);
		} elseif (preg_match('/^[a-f0-9]{40}$/', $head)) {
			$info['commit'] = $head;
		}
		if (null !== $info['commit']) {
			$info['tag'] = self::tagOf($common, $info['commit']);
		}
		// a submodule keeping its own .git directory (not absorbed): declared by a parent repository
		if ('repository' === $kind && null !== self::parentDeclaring($dir)) {
			$info['kind'] = 'submodule';
		}

		return $info;
	}

	/**
	 * The parent repository whose .gitmodules declares this folder as a submodule.
	 *
	 * @param string $dir Folder of the module
	 * @return string|null folder of the parent repository
	 */
	public static function parentDeclaring($dir)
	{
		$dir = rtrim($dir, '/');
		$parent = $dir;
		for ($i = 0; $i < 8; $i++) {
			$up = dirname($parent);
			if ($up === $parent) {
				return null;
			}
			$parent = $up;
			if (is_file($parent.'/.gitmodules')) {
				$rel = substr($dir, strlen($parent) + 1);
				if (preg_match('/^\s*path\s*=\s*'.preg_quote($rel, '/').'\s*$/m', (string) file_get_contents($parent.'/.gitmodules'))) {
					return $parent;
				}
			}
			if (file_exists($parent.'/.git')) {
				return null; // the first repository above does not declare it
			}
		}

		return null;
	}

	/**
	 * @param string $gitdir Git directory of the worktree
	 * @param string $common Common git directory
	 * @param string $ref    Full ref (refs/heads/main)
	 * @return string|null commit
	 */
	private static function resolveRef($gitdir, $common, $ref)
	{
		foreach (array($gitdir, $common) as $d) {
			if (is_file($d.'/'.$ref)) {
				$c = trim((string) file_get_contents($d.'/'.$ref));

				return preg_match('/^[a-f0-9]{40}$/', $c) ? $c : null;
			}
		}
		if (is_file($common.'/packed-refs') && preg_match('/^([a-f0-9]{40}) '.preg_quote($ref, '/').'$/m', (string) file_get_contents($common.'/packed-refs'), $m)) {
			return $m[1];
		}

		return null;
	}

	/**
	 * @param string $common Common git directory
	 * @param string $commit Commit
	 * @return string|null a tag pointing to the commit (lightweight or peeled annotated tag)
	 */
	private static function tagOf($common, $commit)
	{
		if (is_dir($common.'/refs/tags')) {
			foreach ((array) glob($common.'/refs/tags/*') as $f) {
				if (is_file($f) && trim((string) file_get_contents($f)) === $commit) {
					return basename($f);
				}
			}
		}
		if (is_file($common.'/packed-refs')) {
			$lines = preg_split('/\R/', (string) file_get_contents($common.'/packed-refs'));
			$last = null;
			foreach ($lines as $l) {
				if (preg_match('#^([a-f0-9]{40}) refs/tags/(.+)$#', $l, $m)) {
					$last = $m[2];
					if ($m[1] === $commit) {
						return $m[2];
					}
				} elseif (null !== $last && '^'.$commit === $l) {
					return $last; // annotated tag, peeled line
				}
			}
		}

		return null;
	}

	/**
	 * @param string $url Remote URL
	 * @return string the URL without user and password
	 */
	public static function stripCredentials($url)
	{
		return (string) preg_replace('#^(https?://)[^/@]+@#i', '$1', (string) $url);
	}

	/**
	 * A git URL reduced to compare two spellings of the same repository (ssh / https, .git, case).
	 *
	 * @param string|null $url URL
	 * @return string|null host/path
	 */
	public static function normalizeGitUrl($url)
	{
		if (null === $url || '' === $url) {
			return null;
		}
		$u = strtolower(self::stripCredentials(trim($url)));
		$u = preg_replace('#^[a-z+]+://#', '', $u);          // scheme
		$u = preg_replace('#^[^@/]+@([^:/]+):#', '$1/', $u); // git@host:path
		$u = preg_replace('#^[^@/]+@#', '', $u);
		$u = preg_replace('#:\d+/#', '/', $u);                 // port

		return rtrim(preg_replace('#\.git$#', '', rtrim($u, '/')), '/');
	}

	/**
	 * The module of the indexes an installed module is: same number, else same git remote, else same name.
	 *
	 * @param array $installed {name, numero, class, remote}
	 * @param array $indexes   repository id => parsed index
	 * @return array|null {repository: id, module: array, by: numero|git|name}
	 */
	public static function match(array $installed, array $indexes)
	{
		$remote = self::normalizeGitUrl(isset($installed['remote']) ? $installed['remote'] : null);
		foreach (array('numero', 'git', 'name') as $by) {
			foreach ($indexes as $repoId => $index) {
				foreach ($index['modules'] as $m) {
					$same = false;
					if ('numero' === $by) {
						$same = !empty($installed['numero']) && $m['numero'] === (int) $installed['numero'] && (null === $m['class'] || empty($installed['class']) || 0 === strcasecmp($m['class'], $installed['class']));
					} elseif ('git' === $by) {
						$same = null !== $remote && null !== $m['git'] && self::normalizeGitUrl($m['git']) === $remote;
					} else {
						$same = strtolower((string) $installed['name']) === $m['name'];
					}
					if ($same) {
						return array('repository' => $repoId, 'module' => $m, 'by' => $by);
					}
				}
			}
		}

		return null;
	}

	/**
	 * The version of the last activation recorded by Dolibarr (>= 15) in the note of MAIN_MODULE_<NAME>.
	 *
	 * @param string|null $note Note of the constant
	 * @return string|null
	 */
	public static function lastActivationVersion($note)
	{
		$d = json_decode((string) $note, true);

		return is_array($d) && isset($d['lastactivationversion']) && '' !== (string) $d['lastactivationversion'] ? (string) $d['lastactivationversion'] : null;
	}
}
