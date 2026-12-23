<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr> — GPL v3 or later.
 * Unit tests of DoliModsLogic, without Dolibarr: php test/unit/logic_test.php
 */
require __DIR__.'/../../class/dolimodslogic.class.php';

$fails = 0;
function check($label, $ok)
{
	global $fails;
	echo ($ok ? 'ok   ' : 'FAIL ').$label."\n";
	$fails += $ok ? 0 : 1;
}

// versions
check('1.10 > 1.9', DoliModsLogic::compareVersions('1.10', '1.9') > 0);
check('v1.2 = 1.2', 0 === DoliModsLogic::compareVersions('v1.2', '1.2'));
check('2.0-dev < 2.0', DoliModsLogic::compareVersions('2.0-dev', '2.0') < 0);

// index
$index = DoliModsLogic::parseIndex(json_encode(array('dolimods' => 1, 'name' => 'test', 'modules' => array(
	array('name' => 'MyMod', 'numero' => 500100, 'class' => 'modMyMod', 'git' => array('url' => 'https://user:secret@git.example.org/acme/mymod.git'),
		'dolibarr' => array('min' => '16.0'),
		'releases' => array(
			array('version' => '1.2.0', 'ref' => 'v1.2.0', 'zip' => array('url' => 'https://x.example.org/mymod-1.2.0.zip', 'sha256' => str_repeat('a', 64)), 'dolibarr' => array('min' => '20.0')),
			array('version' => '1.10.0', 'ref' => 'v1.10.0', 'dolibarr' => array('min' => '23.0', 'max' => '24')),
			array('version' => '1.1.0', 'ref' => 'v1.1.0'),
		),
		'channels' => array('dev' => array('ref' => 'main', 'commit' => str_repeat('b', 40), 'version' => '1.11.0-dev'))),
	array('name' => '../evil'),
))));
check('module name normalized, bad name skipped', array('mymod') === array_keys($index['modules']));
check('releases sorted, highest first', '1.10.0' === $index['modules']['mymod']['releases'][0]['version']);
check('zip without valid sha256 kept with null sha', null === $index['modules']['mymod']['releases'][2]['zip']);

$m = $index['modules']['mymod'];
$t = DoliModsLogic::target($m, 'stable', '24.0.4', '8.3.0');
check('stable on 24 = 1.10.0', '1.10.0' === $t['version']);
$t = DoliModsLogic::target($m, 'stable', '21.0.1', '8.3.0');
check('stable on 21 = 1.2.0 (1.10 needs 23)', '1.2.0' === $t['version']);
$t = DoliModsLogic::target($m, 'stable', '25.0.0', '8.3.0');
check('stable on 25 = 1.2.0 (1.10 max 24)', '1.2.0' === $t['version']);
$t = DoliModsLogic::target($m, 'stable', '17.0.0', '8.3.0');
check('stable on 17 = 1.1.0', '1.1.0' === $t['version']);
$t = DoliModsLogic::target($m, 'channel:dev', '24.0.4', '8.3.0');
check('dev channel', 'main' === $t['ref'] && 'channel' === $t['kind']);
$t = DoliModsLogic::target($m, 'ref:feature-x', '24.0.4', '8.3.0');
check('a fixed ref through git', 'feature-x' === $t['ref'] && 'ref' === $t['kind']);
try {
	DoliModsLogic::parseIndex('{"dolimods": 2, "modules": []}');
	check('newer format refused', false);
} catch (InvalidArgumentException $e) {
	check('newer format refused', true);
}

// git urls and matching
check('git urls compared across ssh / https', DoliModsLogic::normalizeGitUrl('git@git.example.org:acme/MyMod.git') === DoliModsLogic::normalizeGitUrl('https://user:pw@git.example.org/acme/mymod'));
check('credentials stripped', 'https://git.example.org/acme/mymod.git' === DoliModsLogic::stripCredentials('https://user:secret@git.example.org/acme/mymod.git'));
$match = DoliModsLogic::match(array('name' => 'other', 'numero' => 500100, 'class' => 'modMyMod', 'remote' => null), array(7 => $index));
check('matched by number', 'numero' === $match['by'] && 7 === $match['repository']);
$match = DoliModsLogic::match(array('name' => 'other', 'numero' => 1, 'class' => 'modOther', 'remote' => 'git@git.example.org:acme/mymod.git'), array(7 => $index));
check('matched by git remote', 'git' === $match['by']);
check('no match', null === DoliModsLogic::match(array('name' => 'zz', 'numero' => 2, 'class' => 'modZz', 'remote' => null), array(7 => $index)));

// git on disk
$tmp = sys_get_temp_dir().'/dolimods-test-'.bin2hex(random_bytes(4));
mkdir($tmp.'/repo/.git/refs/heads', 0777, true);
mkdir($tmp.'/repo/.git/refs/tags', 0777, true);
file_put_contents($tmp.'/repo/.git/HEAD', "ref: refs/heads/main\n");
file_put_contents($tmp.'/repo/.git/refs/heads/main', str_repeat('c', 40)."\n");
file_put_contents($tmp.'/repo/.git/refs/tags/v1.0', str_repeat('c', 40)."\n");
file_put_contents($tmp.'/repo/.git/config', "[core]\n\tbare = false\n[remote \"origin\"]\n\turl = https://tok@git.example.org/acme/mymod.git\n\tfetch = +refs/heads/*:refs/remotes/origin/*\n");
$g = DoliModsLogic::gitInfo($tmp.'/repo');
check('repository read on disk', 'repository' === $g['kind'] && 'main' === $g['branch'] && 'v1.0' === $g['tag'] && 'https://git.example.org/acme/mymod.git' === $g['remote']);
mkdir($tmp.'/super/.git/modules/mod', 0777, true);
mkdir($tmp.'/super/mod', 0777, true);
file_put_contents($tmp.'/super/mod/.git', "gitdir: ../.git/modules/mod\n");
file_put_contents($tmp.'/super/.git/modules/mod/HEAD', str_repeat('d', 40)."\n");
file_put_contents($tmp.'/super/.git/modules/mod/packed-refs', "# pack-refs with: peeled\n".str_repeat('e', 40)." refs/tags/v2.0\n^".str_repeat('d', 40)."\n");
$g = DoliModsLogic::gitInfo($tmp.'/super/mod');
check('submodule, detached on an annotated tag', 'submodule' === $g['kind'] && 'v2.0' === $g['tag'] && null === $g['branch']);
check('not under git', null === DoliModsLogic::gitInfo($tmp));
// a submodule keeping its own .git directory, declared by the .gitmodules of its parent
mkdir($tmp.'/fork/.git', 0777, true);
mkdir($tmp.'/fork/htdocs/custom/mod/.git', 0777, true);
file_put_contents($tmp.'/fork/.gitmodules', "[submodule \"htdocs/custom/mod\"]\n\tpath = htdocs/custom/mod\n\turl = gitlab:x/mod.git\n");
file_put_contents($tmp.'/fork/htdocs/custom/mod/.git/HEAD', "ref: refs/heads/20.0\n");
$g = DoliModsLogic::gitInfo($tmp.'/fork/htdocs/custom/mod');
check('submodule with its own .git directory', 'submodule' === $g['kind'] && '20.0' === $g['branch']);
exec('rm -rf '.escapeshellarg($tmp));

// search: name, label, description, editor, features; every word, accents and case ignored
$idx = DoliModsLogic::parseIndex(json_encode(array('modules' => array(
	array('name' => 'acmestock', 'label' => 'Acme Stock', 'description' => 'Gestion des entrepôts', 'editor' => array('name' => 'Acme'),
		'features' => array(array('ref' => 'g.lots', 'fr' => 'Suivi des lots et numéros de série', 'en' => 'Lot and serial tracking'), 'Étiquettes code-barres')),
))));
$mod = $idx['modules']['acmestock'];
check('features kept', 2 === count($mod['features']) && 'Étiquettes code-barres' === $mod['features'][1]['label']);
check('search in a feature, without accents', DoliModsLogic::matches($mod, 'etiquettes'));
check('search in the english label of a feature', DoliModsLogic::matches($mod, 'serial'));
check('every word is needed', DoliModsLogic::matches($mod, 'entrepôts acme') && !DoliModsLogic::matches($mod, 'entrepots facture'));
check('empty search keeps all', DoliModsLogic::matches($mod, '  '));

// multi-criteria search and the plan of an installation with its dependencies
$deps = DoliModsLogic::parseIndex(json_encode(array('modules' => array(
	array('name' => 'btp', 'label' => 'BTP', 'description' => 'Chantiers', 'editor' => array('name' => 'Acme'), 'domains' => array(array('code' => 'metiers', 'label' => 'Métiers')),
		'depends' => array(array('name' => 'facture', 'core' => true), array('name' => 'metre'), array('name' => 'subtotal'), 'ghost'), 'conflicts' => array('oldbtp'),
		'releases' => array(array('version' => '2.0', 'ref' => 'v2.0'))),
	array('name' => 'metre', 'label' => 'Métré', 'depends' => array('abricot', 'btp'), 'channels' => array('dev' => array('ref' => 'main', 'commit' => str_repeat('a', 40), 'version' => '1.0'))),
	array('name' => 'abricot', 'label' => 'Abricot', 'features' => array('Bibliothèque commune'), 'releases' => array(array('version' => '1.2', 'ref' => '1.2'))),
	array('name' => 'subtotal', 'label' => 'Sous-totaux', 'features' => array('Sous-totaux et titres dans les documents'), 'releases' => array(array('version' => '3.0', 'ref' => '3.0'))),
))));
$all = array(1 => $deps);
check('depends read, core marked', 'facture' === $deps['modules']['btp']['depends'][0]['name'] && $deps['modules']['btp']['depends'][0]['core']);
$r = DoliModsLogic::search($all, array('q' => 'sous-totaux'), '24.0', '8.3');
check('search by a feature', 1 === count($r) && 'subtotal' === $r[0]['module']['name']);
$r = DoliModsLogic::search($all, array('domain' => 'metiers'), '24.0', '8.3');
check('search by domain', 1 === count($r) && 'btp' === $r[0]['module']['name']);
$r = DoliModsLogic::search($all, array('stable' => 1, 'sort' => 'name'), '24.0', '8.3');
check('stable versions only, sorted by name', array('abricot', 'btp', 'subtotal') === array_map(function ($x) { return $x['module']['name']; }, $r));
$plan = DoliModsLogic::plan('btp', 1, $all, array('oldbtp' => true, 'subtotal' => true), function ($n) { return 'facture' === $n; }, '24.0', '8.3');
check('plan: dependencies first, in order (abricot, metre, btp)', array('abricot', 'metre', 'btp') === array_column($plan['install'], 'name'));
check('plan: installed ones skipped, core to activate, missing and conflicts said', array('facture') === $plan['core'] && array('ghost') === $plan['missing'] && array('btp ↔ oldbtp') === $plan['conflicts'] && !$plan['ok']);

// compatibility shown and enforced
$cx = DoliModsLogic::parseIndex(json_encode(array('modules' => array(
	array('name' => 'oldmod', 'dolibarr' => array('min' => '10.0', 'max' => '14'), 'releases' => array(array('version' => '1.0', 'ref' => 'v1.0'))),
	array('name' => 'newmod', 'depends' => array('oldmod'), 'dolibarr' => array('min' => '19.0'), 'releases' => array(array('version' => '2.0', 'ref' => 'v2.0', 'dolibarr' => array('min' => '20.0', 'max' => '24.99')))),
))));
check('compat label of a module', '10 – 14' === DoliModsLogic::compatLabel(null, $cx['modules']['oldmod']));
check('compat label of a version wins', '20 – 24' === DoliModsLogic::compatLabel($cx['modules']['newmod']['releases'][0], $cx['modules']['newmod']));
check('compat label open', '≥ 19' === DoliModsLogic::compatLabel(null, $cx['modules']['newmod']));
$plan = DoliModsLogic::plan('newmod', 1, array(1 => $cx), array(), function () { return false; }, '24.0.4', '8.3');
check('a dependency incompatible with this Dolibarr blocks the plan', !$plan['ok'] && 1 === count($plan['incompatible']) && 0 === strpos($plan['incompatible'][0], 'oldmod'));

// reactivation
check('last activation version read', '1.2' === DoliModsLogic::lastActivationVersion('{"authorid":1,"ip":"","lastactivationversion":"1.2"}'));
check('no note', null === DoliModsLogic::lastActivationVersion(null));

// popularity and quality
$pq = DoliModsLogic::parseIndex(json_encode(array('format' => 1, 'modules' => array(
	array('name' => 'aaa', 'label' => 'A', 'git' => array('url' => 'https://example.org/a.git'), 'popularity' => array('stars' => 12, 'forks' => 3, 'rating' => array('average' => 4.26, 'count' => 5)), 'quality' => array('score' => 55)),
	array('name' => 'bbb', 'label' => 'B', 'git' => array('url' => 'https://example.org/b.git'), 'popularity' => array('stars' => 40), 'quality' => array('score' => 91)),
	array('name' => 'ccc', 'label' => 'C', 'git' => array('url' => 'https://example.org/c.git'), 'quality' => array('score' => 'x')),
))));
check('stars and forks read', 12 === $pq['modules']['aaa']['stars'] && 3 === $pq['modules']['aaa']['forks']);
check('rating read', 5 === $pq['modules']['aaa']['rating']['count'] && null === $pq['modules']['bbb']['rating']);
check('quality read, bad value ignored', 91 === $pq['modules']['bbb']['quality'] && null === $pq['modules']['ccc']['quality']);
$names = function ($r) {
	return implode(',', array_map(function ($x) {
		return $x['module']['name'];
	}, $r));
};
check('sort by stars', 'bbb,aaa,ccc' === $names(DoliModsLogic::search(array(1 => $pq), array('sort' => 'stars'), '20.0.0', '8.2.0')));
check('sort by quality', 'bbb,aaa,ccc' === $names(DoliModsLogic::search(array(1 => $pq), array('sort' => 'quality'), '20.0.0', '8.2.0')));
check('minimum quality', 'bbb' === $names(DoliModsLogic::search(array(1 => $pq), array('quality' => 60), '20.0.0', '8.2.0')));

// licenses
check('free licenses', DoliModsLogic::isFreeLicense('GPL-3.0') && DoliModsLogic::isFreeLicense('AGPL-3.0') && DoliModsLogic::isFreeLicense('MIT') && !DoliModsLogic::isFreeLicense('BSL-1.0') && !DoliModsLogic::isFreeLicense(''));
$li = DoliModsLogic::parseIndex(json_encode(array('format' => 1, 'modules' => array(
	array('name' => 'lfree', 'label' => 'F', 'git' => array('url' => 'https://example.org/f.git'), 'license' => 'GPL-3.0'),
	array('name' => 'lnone', 'label' => 'N', 'git' => array('url' => 'https://example.org/n.git')),
))));
check('filter free license', 'lfree' === $names(DoliModsLogic::search(array(1 => $li), array('license' => 'free'), '20.0.0', '8.2.0')));
check('filter unknown license', 'lnone' === $names(DoliModsLogic::search(array(1 => $li), array('license' => 'unknown'), '20.0.0', '8.2.0')));

echo $fails ? "\n$fails échec(s)\n" : "\ntout est vert\n";
exit($fails ? 1 : 0);
