<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr> — GPL v3 or later.
 * Tests of the extraction and of the checks of DoliModsInstaller, on a Dolibarr instance:
 *   php test/unit/installer_test.php /path/to/htdocs
 * Archives built on the fly in a temporary folder; nothing is written in the instance.
 */
if (empty($argv[1]) || !is_file($argv[1].'/master.inc.php')) {
	fwrite(STDERR, "usage: php installer_test.php <htdocs>\n");
	exit(2);
}
define('NOSESSION', 1);
define('NOREQUIREUSER', 1);
define('NOREQUIREHTML', 1);
define('NOREQUIRESOC', 1);
require rtrim($argv[1], '/').'/master.inc.php';
require __DIR__.'/../../class/dolimodsinstaller.class.php';

$fails = 0;
function check($label, $ok)
{
	global $fails;
	echo ($ok ? 'ok   ' : 'FAIL ').$label."\n";
	$fails += $ok ? 0 : 1;
}
$tmp = sys_get_temp_dir().'/dolimods-inst-'.bin2hex(random_bytes(4));
mkdir($tmp);
$make = function ($file, array $entries) {
	$z = new ZipArchive();
	$z->open($file, ZipArchive::CREATE);
	foreach ($entries as $name => $content) {
		$z->addFromString($name, $content);
	}
	$z->close();
};
$descriptor = '<?php class modAcme { public function __construct($db) { $this->numero = 500123; $this->version = "2.0"; } }';
$module = array('name' => 'acme', 'class' => 'modAcme', 'numero' => 500123);

$make($tmp.'/good.zip', array('acme/core/modules/modAcme.class.php' => $descriptor, 'acme/README.md' => 'x'));
$dir = DoliModsInstaller::extract($tmp.'/good.zip', $tmp.'/good', $err);
check('a sound archive is extracted', null !== $dir && is_file($tmp.'/good/acme/README.md'));
check('its module folder is found', $tmp.'/good/acme' === DoliModsInstaller::moduleRoot($dir, 'acme', $module, $err));

$make($tmp.'/flat.zip', array('core/modules/modAcme.class.php' => $descriptor));
$dir = DoliModsInstaller::extract($tmp.'/flat.zip', $tmp.'/flat', $err);
check('an archive without a top folder works too', $tmp.'/flat' === DoliModsInstaller::moduleRoot($dir, 'acme', $module, $err));

$make($tmp.'/other.zip', array('acme/core/modules/modAcme.class.php' => str_replace('500123', '777', $descriptor)));
$dir = DoliModsInstaller::extract($tmp.'/other.zip', $tmp.'/other', $err);
check('a module of another number is refused', null === DoliModsInstaller::moduleRoot($dir, 'acme', $module, $err) && 'MMIDoliModsErrorWrongModule' === $err);

$make($tmp.'/none.zip', array('acme/README.md' => 'x'));
$dir = DoliModsInstaller::extract($tmp.'/none.zip', $tmp.'/none', $err);
check('an archive without descriptor is refused', null === DoliModsInstaller::moduleRoot($dir, 'acme', $module, $err) && 'MMIDoliModsErrorNoDescriptor' === $err);

$make($tmp.'/path.zip', array('acme/core/modules/modAcme.class.php' => $descriptor, '../../evil.php' => '<?php'));
check('a path leaving the folder is refused', null === DoliModsInstaller::extract($tmp.'/path.zip', $tmp.'/path', $err) && 'MMIDoliModsErrorZipPath' === $err && !file_exists(dirname($tmp).'/evil.php'));

$z = new ZipArchive();
$z->open($tmp.'/link.zip', ZipArchive::CREATE);
$z->addFromString('acme/core/modules/modAcme.class.php', $descriptor);
$z->addFromString('acme/link', '/etc/passwd');
$z->setExternalAttributesName('acme/link', ZipArchive::OPSYS_UNIX, 0120777 << 16);
$z->close();
check('a symbolic link is refused', null === DoliModsInstaller::extract($tmp.'/link.zip', $tmp.'/link', $err) && 'MMIDoliModsErrorZipLink' === $err);

check('git is found', DoliModsInstaller::gitAvailable());

exec('rm -rf '.escapeshellarg($tmp));
echo $fails ? "\n$fails échec(s)\n" : "\ntout est vert\n";
exit($fails ? 1 : 0);
