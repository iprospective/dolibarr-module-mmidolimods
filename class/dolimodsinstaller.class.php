<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/dolimodsinstaller.class.php
 * \ingroup mmidolimods
 * \brief   Installs or updates a module: from a zip (sha256 checked, extracted without any path leaving its
 *          folder, the replaced version kept aside) or with git (fetch + checkout of the ref, never over
 *          local changes). Nothing of the module is run here: its descriptor is read as text.
 */
require_once __DIR__.'/dolimodslogic.class.php';
require_once __DIR__.'/dolimodsrepository.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

/**
 * Installer of modules.
 */
class DoliModsInstaller
{
	/** Largest archive accepted (bytes) */
	const MAX_ZIP = 100 * 1024 * 1024;

	/** @var DoliDB */
	public $db;
	/** @var string[] what was done, for the page */
	public $log = array();
	/** @var string */
	public $error = '';
	/** @var bool update a module under git even with local changes: they are set aside in a stash first */
	public $force = false;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @return string the folder where new modules are installed (the first alternative root, custom/)
	 */
	public static function customRoot()
	{
		global $conf;
		foreach ((array) $conf->file->dol_document_root as $k => $dir) {
			if ('main' !== $k && is_dir($dir)) {
				return rtrim($dir, '/');
			}
		}

		return rtrim(DOL_DOCUMENT_ROOT, '/').'/custom';
	}

	/**
	 * @return bool whether git can be run here
	 */
	public static function gitAvailable()
	{
		if (!function_exists('proc_open') || in_array('proc_open', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
			return false;
		}
		$r = self::run(array('git', '--version'), null);

		return 0 === $r['code'];
	}

	/**
	 * Runs a command without a shell.
	 *
	 * @param string[]    $cmd Command and arguments
	 * @param string|null $cwd Folder
	 * @param array       $env Environment added
	 * @return array{code: int, out: string}
	 */
	public static function run(array $cmd, $cwd, array $env = array())
	{
		// the folder of a module often belongs to another user than the web server: git refuses it
		// (« dubious ownership ») unless that very folder is declared safe — for this command only
		if (isset($cmd[0]) && 'git' === $cmd[0] && null !== $cwd) {
			array_splice($cmd, 1, 0, array('-c', 'safe.directory='.$cwd));
		}
		$env = array_merge(array('GIT_TERMINAL_PROMPT' => '0', 'PATH' => getenv('PATH') ?: '/usr/bin:/bin', 'HOME' => sys_get_temp_dir()), $env);
		$p = @proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, $cwd, $env);
		if (!is_resource($p)) {
			return array('code' => -1, 'out' => 'proc_open failed');
		}
		$out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);

		return array('code' => proc_close($p), 'out' => trim((string) $out));
	}

	/**
	 * Installs or updates a module to the version chosen.
	 *
	 * @param string             $name      Name of the module
	 * @param array              $module    Module of the index
	 * @param array              $target    Version (DoliModsLogic::target)
	 * @param DoliModsRepository $repo      Its repository (key for the downloads)
	 * @param array|null         $installed The module as installed (DoliModsInventory::installed), null when new
	 * @param string             $method    auto, zip, git
	 * @return bool
	 */
	public function install($name, array $module, array $target, DoliModsRepository $repo, $installed, $method = 'auto')
	{
		if (!preg_match('/^[a-z0-9_]{1,64}$/', $name)) {
			$this->error = 'MMIDoliModsErrorName';

			return false;
		}
		if (isset($target['compatible']) && !$target['compatible']) {
			$this->error = 'MMIDoliModsErrorIncompatible'; // this version does not declare this Dolibarr or this PHP

			return false;
		}
		$git = null !== $installed && null !== $installed['git'];
		if ('auto' === $method) {
			// a module under git stays under git; otherwise the archive, or git when the version has no archive
			$method = $git || (null === $target['zip'] && null !== $module['git'] && null !== $target['ref']) ? 'git' : 'zip';
		}
		if ('git' === $method) {
			$ok = $git ? $this->gitUpdate($installed, $target, $module, $repo) : $this->gitClone($name, $target, $module, $repo);
		} else {
			if ($git) {
				$this->error = 'MMIDoliModsErrorZipOverGit';

				return false;
			}
			$ok = $this->zipInstall($name, $module, $target, $repo, $installed);
		}
		if ($ok) {
			$this->recordInstall($name, $target, 'stable' === $module['default_channel'] ? 'stable' : 'channel:'.$module['default_channel'], (int) $repo->id);
		}

		return $ok;
	}

	/**
	 * @param string $name   Module
	 * @param array  $target Version installed
	 * @param string $track  What a module installed for the first time follows: the default of its repository
	 * @param int    $repoId Repository it comes from
	 * @return void
	 */
	private function recordInstall($name, array $target, $track, $repoId)
	{
		global $conf;
		// what was installed: the commit when the version names one (a channel moves without changing its number)
		$installedRef = null !== $target['commit'] ? $target['commit'] : $target['ref'];
		$set = "installed_version = ".(null === $target['version'] ? 'NULL' : "'".$this->db->escape($target['version'])."'")
			.", installed_ref = ".(null === $installedRef ? 'NULL' : "'".$this->db->escape($installedRef)."'")
			.", installed_at = '".$this->db->idate(dol_now())."'";
		$res = $this->db->query('UPDATE '.MAIN_DB_PREFIX.'mmidolimods_tracking SET '.$set.' WHERE entity = '.((int) $conf->entity)." AND module = '".$this->db->escape($name)."'");
		if (!$res || $this->db->affected_rows($res) < 1) {
			$this->db->query('INSERT INTO '.MAIN_DB_PREFIX.'mmidolimods_tracking (entity, module, fk_repository, track, method, installed_version, installed_ref, installed_at) VALUES ('.((int) $conf->entity).", '".$this->db->escape($name)."', ".((int) $repoId).", '".$this->db->escape($track)."', 'auto', "
				.(null === $target['version'] ? 'NULL' : "'".$this->db->escape($target['version'])."'").', '.(null === $installedRef ? 'NULL' : "'".$this->db->escape($installedRef)."'").", '".$this->db->idate(dol_now())."')");
		}
	}

	/**
	 * Carries out a plan (DoliModsLogic::plan): the modules in order, dependencies first, stopping at the
	 * first failure; then, when asked, the module enabled the way the page of the modules of Dolibarr does
	 * it — with its dependencies, those of the core and those just installed.
	 *
	 * @param array                $plan         The plan
	 * @param DoliModsRepository[] $repositories Repositories by id
	 * @param string|null          $activate     Name of the module to enable afterwards, or null
	 * @return array{ok: bool, installed: list<string>, failed: ?string, activated: bool}
	 */
	public function installPlan(array $plan, array $repositories, $activate = null)
	{
		$out = array('ok' => false, 'installed' => array(), 'failed' => null, 'activated' => false);
		foreach ($plan['install'] as $step) {
			if (!isset($repositories[$step['repository']])) {
				$out['failed'] = $step['name'];
				$this->error = 'MMIDoliModsErrorNoRepository';

				return $out;
			}
			$this->log[] = '— '.$step['name'];
			if (!$this->install($step['name'], $step['module'], $step['target'], $repositories[$step['repository']], null, 'auto')) {
				$out['failed'] = $step['name'];

				return $out;
			}
			$out['installed'][] = $step['name'];
		}
		$out['ok'] = true;
		if (null !== $activate) {
			$class = self::descriptorClass(self::customRoot().'/'.$activate);
			if (null === $class) {
				$this->error = 'MMIDoliModsErrorNoDescriptor';
				$out['ok'] = false;

				return $out;
			}
			require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
			$r = activateModule($class, 1, 0, 'acceptredirect');
			$errors = isset($r['errors']) ? array_filter((array) $r['errors']) : array();
			if (!empty($errors)) {
				$this->error = 'MMIDoliModsErrorActivate';
				$this->log = array_merge($this->log, array_map('strval', $errors));
				$out['ok'] = false;

				return $out;
			}
			$out['activated'] = true;
		}

		return $out;
	}

	/** @return string|null the class of the descriptor of a module folder (modXxx) */
	public static function descriptorClass($dir)
	{
		foreach ((array) glob(rtrim($dir, '/').'/core/modules/mod*.class.php') as $f) {
			if (preg_match('/^mod[A-Za-z0-9_]+$/', basename($f, '.class.php'))) {
				return basename($f, '.class.php');
			}
		}

		return null;
	}

	// ------------------------------------------------------------------ zip

	/**
	 * @return bool
	 */
	private function zipInstall($name, array $module, array $target, DoliModsRepository $repo, $installed)
	{
		global $conf;
		if (null === $target['zip']) {
			$this->error = 'MMIDoliModsErrorNoZip';

			return false;
		}
		if (null === $target['zip']['sha256']) {
			$this->error = 'MMIDoliModsErrorNoChecksum';

			return false;
		}
		if (!class_exists('ZipArchive')) {
			$this->error = 'MMIDoliModsErrorNoZipArchive';

			return false;
		}
		$temp = $conf->mmidolimods->dir_output.'/temp/'.$name.'-'.dol_print_date(dol_now(), '%Y%m%d%H%M%S').'-'.bin2hex(random_bytes(3));
		dol_mkdir($temp);
		try {
			$file = $temp.'/archive.zip';
			if (!$this->download($target['zip']['url'], $file, $repo)) {
				return false;
			}
			if (!hash_equals($target['zip']['sha256'], hash_file('sha256', $file))) {
				$this->error = 'MMIDoliModsErrorChecksum';

				return false;
			}
			$this->log[] = 'sha256 ok';
			$dir = self::extract($file, $temp.'/x', $error);
			if (null === $dir) {
				$this->error = $error;

				return false;
			}
			$root = self::moduleRoot($dir, $name, $module, $error);
			if (null === $root) {
				$this->error = $error;

				return false;
			}
			$dest = null !== $installed ? $installed['dir'] : self::customRoot().'/'.$name;
			if (null === $installed && file_exists($dest)) {
				// an empty folder (a submodule not initialized, for instance) takes the module; anything else is kept
				if (!is_dir($dest) || array() !== array_diff((array) scandir($dest), array('.', '..')) || !@rmdir($dest)) {
					$this->error = 'MMIDoliModsErrorFolderExists';

					return false;
				}
			}
			if (!is_writable(dirname($dest)) || (file_exists($dest) && !is_writable($dest))) {
				$this->error = 'MMIDoliModsErrorNotWritable';

				return false;
			}
			// the version replaced is kept aside, then the new one takes its place; any failure puts it back
			$backup = null;
			if (null !== $installed) {
				$backup = $conf->mmidolimods->dir_output.'/backup/'.$name.'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $installed['version']).'-'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
				dol_mkdir(dirname($backup));
				if (!self::move($dest, $backup)) {
					$this->error = 'MMIDoliModsErrorBackup';

					return false;
				}
				$this->log[] = 'backup '.$backup;
			}
			if (!self::move($root, $dest)) {
				if (null !== $backup) {
					self::move($backup, $dest);
				}
				$this->error = 'MMIDoliModsErrorMove';

				return false;
			}
			$this->log[] = 'installed '.$dest;

			return true;
		} finally {
			dol_delete_dir_recursive($temp);
		}
	}

	/**
	 * @return bool
	 */
	private function download($url, $file, DoliModsRepository $repo)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
		$local = getDolGlobalInt('MMIDOLIMODS_ALLOW_LOCAL_URL') ? 2 : 0;
		$headers = $repo->headersFor($url);
		$withKey = count(array_filter($headers, function ($h) {
			return 0 === stripos($h, 'Authorization:');
		})) > 0;
		$r = getURLContent($url, 'GET', '', $withKey ? 0 : 1, $headers, array('https', 'http'), $local);
		if (!empty($r['curl_error_no']) || 200 !== (int) $r['http_code']) {
			$this->error = 'MMIDoliModsErrorDownload';
			$this->log[] = !empty($r['curl_error_no']) ? $r['curl_error_msg'] : 'HTTP '.$r['http_code'];

			return false;
		}
		if (strlen($r['content']) > self::MAX_ZIP) {
			$this->error = 'MMIDoliModsErrorTooLarge';

			return false;
		}

		return false !== file_put_contents($file, $r['content']);
	}

	/**
	 * Extracts an archive entry by entry: no absolute path, no « .. », no symbolic link.
	 *
	 * @param string      $file  Archive
	 * @param string      $to    Folder (created)
	 * @param string|null $error Error
	 * @return string|null the folder, or null
	 */
	public static function extract($file, $to, &$error)
	{
		$zip = new ZipArchive();
		if (true !== $zip->open($file)) {
			$error = 'MMIDoliModsErrorZip';

			return null;
		}
		@mkdir($to, 0775, true);
		$total = 0;
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$st = $zip->statIndex($i);
			$path = str_replace('\\', '/', (string) $st['name']);
			if ('' === $path || '/' === $path[0] || preg_match('#(^|/)\.\.(/|$)#', $path) || preg_match('/^[a-z]:/i', $path)) {
				$zip->close();
				$error = 'MMIDoliModsErrorZipPath';

				return null;
			}
			// unix mode in the high bits of the external attributes: a symbolic link is refused
			if ($zip->getExternalAttributesIndex($i, $os, $attr) && ZipArchive::OPSYS_UNIX === $os && 0120000 === (($attr >> 16) & 0170000)) {
				$zip->close();
				$error = 'MMIDoliModsErrorZipLink';

				return null;
			}
			$total += (int) $st['size'];
			if ($total > 5 * self::MAX_ZIP) {
				$zip->close();
				$error = 'MMIDoliModsErrorTooLarge';

				return null;
			}
			$dest = $to.'/'.$path;
			if ('/' === substr($path, -1)) {
				@mkdir($dest, 0775, true);
				continue;
			}
			@mkdir(dirname($dest), 0775, true);
			$in = $zip->getStream($st['name']);
			if (false === $in || false === file_put_contents($dest, $in)) {
				$zip->close();
				$error = 'MMIDoliModsErrorZip';

				return null;
			}
			fclose($in);
		}
		$zip->close();

		return $to;
	}

	/**
	 * The folder of the module in an extracted archive (the archive itself, or its single folder), checked:
	 * it holds a descriptor whose class and number are those of the index.
	 *
	 * @return string|null
	 */
	public static function moduleRoot($dir, $name, array $module, &$error)
	{
		$candidates = array($dir);
		$entries = array_values(array_diff((array) scandir($dir), array('.', '..', '__MACOSX')));
		if (1 === count($entries) && is_dir($dir.'/'.$entries[0])) {
			$candidates[] = $dir.'/'.$entries[0];
		}
		foreach ($candidates as $c) {
			$descriptors = (array) glob($c.'/core/modules/mod*.class.php');
			foreach ($descriptors as $d) {
				$text = (string) file_get_contents($d);
				$class = basename($d, '.class.php');
				if (null !== $module['class'] && 0 !== strcasecmp($class, $module['class'])) {
					continue;
				}
				if (null === $module['class'] && 0 !== strcasecmp(preg_replace('/^mod/i', '', $class), $name)) {
					continue;
				}
				if (null !== $module['numero'] && preg_match('/\$this->numero\s*=\s*[\'"]?(\d+)/', $text, $m) && (int) $m[1] !== $module['numero']) {
					$error = 'MMIDoliModsErrorWrongModule';

					return null;
				}

				return $c;
			}
		}
		$error = 'MMIDoliModsErrorNoDescriptor';

		return null;
	}

	/**
	 * Moves a folder (rename, or copy then delete across file systems).
	 *
	 * @return bool
	 */
	public static function move($from, $to)
	{
		if (@rename($from, $to)) {
			return true;
		}
		$r = self::run(array('cp', '-a', $from, $to), null);
		if (0 !== $r['code']) {
			return false;
		}
		self::run(array('rm', '-rf', '--', $from), null);

		return !file_exists($from);
	}

	// ------------------------------------------------------------------ git

	/**
	 * Arguments of git that carry the key of the repository, only when the remote is on its host.
	 *
	 * @return string[]
	 */
	private static function gitAuth($remote, DoliModsRepository $repo)
	{
		if ('' === $repo->apikey || null === $remote || strtolower((string) parse_url($remote, PHP_URL_HOST)) !== strtolower((string) parse_url($repo->url, PHP_URL_HOST))) {
			return array();
		}

		return array('-c', 'http.extraHeader=Authorization: Bearer '.$repo->apikey);
	}

	/**
	 * @return bool
	 */
	private function gitUpdate(array $installed, array $target, array $module, DoliModsRepository $repo)
	{
		if (!self::gitAvailable()) {
			$this->error = 'MMIDoliModsErrorNoGit';

			return false;
		}
		$dir = $installed['dir'];
		$ref = $target['ref'];
		if (null === $ref) {
			$this->error = 'MMIDoliModsErrorNoRef';

			return false;
		}
		$status = self::run(array('git', 'status', '--porcelain', '--untracked-files=no'), $dir);
		if (0 !== $status['code']) {
			$this->error = 'MMIDoliModsErrorGitStatus';
			$this->log[] = $status['out'];

			return false;
		}
		if ('' !== $status['out']) {
			if (!$this->force) {
				$this->error = 'MMIDoliModsErrorLocalChanges';
				$this->log[] = $status['out'];

				return false;
			}
			// forced: the local changes are set aside, never lost (git stash list / git stash pop to get them back)
			$label = 'mmidolimods '.dol_print_date(dol_now(), '%Y-%m-%d %H:%M').' : modifications locales avant mise à jour';
			$stash = self::run(array('git', '-c', 'user.name=MMI DoliMods', '-c', 'user.email=mmidolimods@localhost', 'stash', 'push', '-m', $label), $dir);
			if (0 !== $stash['code']) {
				$this->error = 'MMIDoliModsErrorStash';
				$this->log[] = $stash['out'];

				return false;
			}
			$this->log[] = 'git stash: '.$label.' (git stash list, git stash pop)';
		}
		// the source is the git URL the repository gives for the module: the remote « origin » of a module is
		// often usable by its developer only (an ssh alias, a key) and not by the user of the web server
		$source = null !== $module['git'] ? $module['git'] : null;
		$auth = self::gitAuth(null !== $source ? $source : $installed['git']['remote'], $repo);
		if (null !== $source && !preg_match('#^[a-z+]+://#i', $source) && is_dir($source)) {
			$auth = array_merge($auth, array('-c', 'safe.directory='.$source)); // a repository on this machine
		}
		if (null !== $source) {
			$fetch = self::run(array_merge(array('git'), $auth, array('fetch', '--tags', '--', $source, $ref)), $dir);
		} else {
			$fetch = self::run(array_merge(array('git'), $auth, array('fetch', '--tags', '--prune', 'origin')), $dir);
		}
		$this->log[] = 'git fetch '.(null !== $source ? DoliModsLogic::stripCredentials($source) : 'origin').' '.$ref.': '.$fetch['out'];
		if (0 !== $fetch['code']) {
			$this->error = preg_match('/Could not resolve hostname|Permission denied \(publickey|Host key verification failed|could not read Username|Authentication failed|terminal prompts disabled/i', $fetch['out'])
				? (null !== $source ? 'MMIDoliModsErrorGitSourceUnreachable' : 'MMIDoliModsErrorGitOriginUnreachable')
				: 'MMIDoliModsErrorGitFetch';

			return false;
		}
		if (null !== $source) {
			// what was fetched is FETCH_HEAD: the branch followed moves forward, anything else is checked out as it is
			$current = self::run(array('git', 'rev-parse', '--abbrev-ref', 'HEAD'), $dir)['out'];
			if ($current === $ref) {
				$co = self::run(array('git', 'merge', '--ff-only', 'FETCH_HEAD'), $dir);
			} else {
				$co = self::run(array('git', '-c', 'advice.detachedHead=false', 'checkout', '--detach', null !== $target['commit'] ? $target['commit'] : 'FETCH_HEAD'), $dir);
			}
			$this->log[] = 'git checkout '.$ref.': '.$co['out'];
			$ok = 0 === $co['code'];
		} else {
			// a branch is followed (checkout + fast forward), a tag or a commit is checked out as it is
			$isBranch = 0 === self::run(array('git', 'show-ref', '--verify', '--quiet', 'refs/remotes/origin/'.$ref), $dir)['code'];
			if ($isBranch) {
				$co = self::run(array('git', 'checkout', $ref), $dir);
				if (0 !== $co['code']) {
					$co = self::run(array('git', 'checkout', '-b', $ref, 'origin/'.$ref), $dir);
				}
				$merge = 0 === $co['code'] ? self::run(array('git', 'merge', '--ff-only', 'origin/'.$ref), $dir) : $co;
				$this->log[] = 'git checkout '.$ref.': '.$merge['out'];
				$ok = 0 === $merge['code'];
			} else {
				$co = self::run(array('git', '-c', 'advice.detachedHead=false', 'checkout', null !== $target['commit'] ? $target['commit'] : $ref), $dir);
				$this->log[] = 'git checkout '.$ref.': '.$co['out'];
				$ok = 0 === $co['code'];
			}
		}
		if (!$ok) {
			$this->error = 'MMIDoliModsErrorGitCheckout';

			return false;
		}
		if ('submodule' === $installed['git']['kind']) {
			$this->log[] = 'submodule moved: commit the new pointer in the parent repository';
		}

		return true;
	}

	/**
	 * @return bool
	 */
	private function gitClone($name, array $target, array $module, DoliModsRepository $repo)
	{
		if (!self::gitAvailable()) {
			$this->error = 'MMIDoliModsErrorNoGit';

			return false;
		}
		if (null === $module['git']) {
			$this->error = 'MMIDoliModsErrorNoGitUrl';

			return false;
		}
		$dest = self::customRoot().'/'.$name;
		// an empty folder (a submodule not initialized, for instance) takes the module; anything else is kept
		if (file_exists($dest) && (!is_dir($dest) || array() !== array_diff((array) scandir($dest), array('.', '..')) || !@rmdir($dest))) {
			$this->error = 'MMIDoliModsErrorFolderExists';

			return false;
		}
		$args = array_merge(array('git'), self::gitAuth($module['git'], $repo), array('clone', '--quiet'));
		if (null !== $target['ref'] && null === $target['commit']) {
			$args = array_merge($args, array('--branch', $target['ref']));
		}
		$clone = self::run(array_merge($args, array('--', $module['git'], $dest)), null);
		$this->log[] = 'git clone: '.$clone['out'];
		if (0 !== $clone['code']) {
			$this->error = 'MMIDoliModsErrorGitClone';

			return false;
		}
		if (null !== $target['commit']) {
			$co = self::run(array('git', '-c', 'advice.detachedHead=false', 'checkout', $target['commit']), $dest);
			if (0 !== $co['code']) {
				$this->error = 'MMIDoliModsErrorGitCheckout';

				return false;
			}
		}
		$error = null;
		if (null === self::moduleRoot($dest, $name, $module, $error)) {
			self::run(array('rm', '-rf', '--', $dest), null);
			$this->error = $error;

			return false;
		}

		return true;
	}

	// ------------------------------------------------------------------ backups

	/**
	 * @param string $name Module
	 * @return array<string, int> folder => date, the most recent first
	 */
	public static function backups($name)
	{
		global $conf;
		$out = array();
		foreach ((array) glob($conf->mmidolimods->dir_output.'/backup/'.$name.'-*', GLOB_ONLYDIR) as $d) {
			$out[basename($d)] = filemtime($d);
		}
		arsort($out);

		return $out;
	}

	/**
	 * Puts a saved version back in place of the current one (which is saved in turn).
	 *
	 * @param array  $installed Module as installed
	 * @param string $backup    Folder name from backups()
	 * @return bool
	 */
	public function restore(array $installed, $backup)
	{
		global $conf;
		$name = $installed['name'];
		if (!isset(self::backups($name)[$backup]) || null !== $installed['git']) {
			$this->error = null !== $installed['git'] ? 'MMIDoliModsErrorRestoreGit' : 'MMIDoliModsErrorNoBackup';

			return false;
		}
		$from = $conf->mmidolimods->dir_output.'/backup/'.$backup;
		$keep = $conf->mmidolimods->dir_output.'/backup/'.$name.'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $installed['version']).'-'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
		if (!self::move($installed['dir'], $keep)) {
			$this->error = 'MMIDoliModsErrorBackup';

			return false;
		}
		if (!self::move($from, $installed['dir'])) {
			self::move($keep, $installed['dir']);
			$this->error = 'MMIDoliModsErrorMove';

			return false;
		}
		$this->log[] = 'restored '.$backup;
		// the version restored is in the name of the backup: <module>-<version>-<date>
		if (preg_match('/^'.preg_quote($name, '/').'-(.+)-\d{14}$/', $backup, $m)) {
			$this->db->query('UPDATE '.MAIN_DB_PREFIX."mmidolimods_tracking SET installed_version = '".$this->db->escape($m[1])."', installed_ref = NULL, installed_at = '".$this->db->idate(dol_now())."' WHERE entity = ".((int) $conf->entity)." AND module = '".$this->db->escape($name)."'");
		}

		return true;
	}
}
