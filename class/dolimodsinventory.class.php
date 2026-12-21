<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/dolimodsinventory.class.php
 * \ingroup mmidolimods
 * \brief   The modules installed outside the core (custom/ and alternative roots), what they declare, how they
 *          are installed (git repository, submodule, plain files), whether they are enabled and whether the
 *          version installed is the one last activated — then, with the indexes of the repositories, what
 *          can be updated.
 */
require_once __DIR__.'/dolimodslogic.class.php';
require_once __DIR__.'/dolimodsrepository.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

/**
 * Inventory of the installed modules.
 */
class DoliModsInventory
{
	/** @var DoliDB */
	public $db;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * The modules installed outside the core, read from their descriptors as the page of the modules of
	 * Dolibarr does.
	 *
	 * @return array<string, array> name => {name, class, numero, label, version, url_last_version, enabled, const_name,
	 *                              last_activation, needs_reactivation, dir, writable, git}
	 */
	public function installed()
	{
		global $conf, $langs;
		$core = realpath(DOL_DOCUMENT_ROOT.'/core/modules');
		$out = array();
		$notes = $this->activationNotes();
		foreach (dolGetModulesDirs() as $dir) {
			$real = realpath($dir);
			if (false === $real || $real === $core || !is_dir($real)) {
				continue;
			}
			foreach ((array) glob($real.'/mod*.class.php') as $file) {
				$class = basename($file, '.class.php');
				if (!preg_match('/^mod[A-Za-z0-9_]+$/', $class)) {
					continue;
				}
				try {
					include_once $file;
					if (!class_exists($class)) {
						continue;
					}
					$mod = new $class($this->db);
				} catch (Throwable $e) {
					dol_syslog('MMIDoliMods: descriptor '.$file.' unreadable: '.$e->getMessage(), LOG_WARNING);
					continue;
				}
				if (!empty($mod->core_enabled) || !empty($mod->always_enabled)) {
					continue;
				}
				$name = strtolower((string) $mod->name);
				$root = dirname($real, 2); // custom/<module>
				$version = is_string($mod->version) ? $mod->version : '';
				$constName = !empty($mod->const_name) ? $mod->const_name : 'MAIN_MODULE_'.strtoupper($name);
				$enabled = isModEnabled($name);
				$last = isset($notes[$constName]) ? DoliModsLogic::lastActivationVersion($notes[$constName]) : null;
				$label = $mod->getName();
				// its setup page, built the way the page of the modules of Dolibarr does
				$setup = null;
				$pages = is_array($mod->config_page_url) ? array_values($mod->config_page_url) : (empty($mod->config_page_url) ? array() : array((string) $mod->config_page_url));
				if (!empty($pages) && is_string($pages[0]) && '' !== $pages[0]) {
					if (preg_match('/^([^@]+)@([^@]+)$/', $pages[0], $rg)) {
						$setup = dol_buildpath('/'.$rg[2].'/admin/'.$rg[1], 1);
					} else {
						// a page of the core: relative to its admin/ folder, as on the page of the modules
						$setup = preg_match('#^(/|https?://)#', $pages[0]) ? $pages[0] : DOL_URL_ROOT.'/admin/'.$pages[0];
					}
				}
				$need = is_array($mod->need_dolibarr_version) && !empty($mod->need_dolibarr_version) ? implode('.', array_slice($mod->need_dolibarr_version, 0, 2)) : null;
				$out[$name] = array(
					'name' => $name,
					'class' => $class,
					'numero' => (int) $mod->numero,
					'label' => is_string($label) && '' !== $label ? $label : $name,
					'version' => $version,
					'url_last_version' => !empty($mod->url_last_version) ? (string) $mod->url_last_version : null,
					'setup_url' => $setup,
					'need_dolibarr' => $need,
					'enabled' => $enabled,
					'const_name' => $constName,
					'last_activation' => $last,
					// enabled, and the code is not the version that was activated (tables, menus, rights may lag)
					'needs_reactivation' => $enabled && null !== $last && '' !== $version && !in_array($version, array('development', 'experimental', 'dolibarr'), true) && 0 !== DoliModsLogic::compareVersions($version, $last),
					'dir' => $root,
					'writable' => is_writable($root) && is_writable(dirname($root)),
					'git' => DoliModsLogic::gitInfo($root),
				);
			}
		}
		ksort($out);

		return $out;
	}

	/**
	 * @return array<string, string> MAIN_MODULE_xxx => note (lastactivationversion…)
	 */
	private function activationNotes()
	{
		global $conf;
		$out = array();
		$res = $this->db->query('SELECT name, note FROM '.MAIN_DB_PREFIX."const WHERE name LIKE 'MAIN\\_MODULE\\_%' AND entity IN (0, ".((int) $conf->entity).') ORDER BY entity');
		if ($res) {
			while ($o = $this->db->fetch_object($res)) {
				if (null !== $o->note && '' !== $o->note) {
					$out[$o->name] = $o->note;
				}
			}
		}

		return $out;
	}

	/**
	 * What follows each installed module (llx_mmidolimods_tracking).
	 *
	 * @return array<string, array{fk_repository: ?int, track: string, method: string}>
	 */
	public function tracking()
	{
		global $conf;
		$out = array();
		$res = $this->db->query('SELECT module, fk_repository, track, method, installed_ref FROM '.MAIN_DB_PREFIX.'mmidolimods_tracking WHERE entity = '.((int) $conf->entity));
		if ($res) {
			while ($o = $this->db->fetch_object($res)) {
				$out[$o->module] = array('fk_repository' => null === $o->fk_repository ? null : (int) $o->fk_repository, 'track' => (string) $o->track, 'method' => (string) $o->method, 'installed_ref' => null === $o->installed_ref ? null : (string) $o->installed_ref);
			}
		}

		return $out;
	}

	/**
	 * Sets what a module follows.
	 *
	 * @param string   $module Name
	 * @param int|null $repoId Repository (null: the first that has it)
	 * @param string   $track  stable, channel:<name>, ref:<ref>
	 * @param string   $method auto, zip, git
	 * @return bool
	 */
	public function setTracking($module, $repoId, $track, $method = 'auto')
	{
		global $conf;
		if (!preg_match('/^[a-z0-9_]{1,64}$/', $module) || !preg_match('#^(stable|channel:[a-z0-9_-]{1,32}|ref:[A-Za-z0-9._/-]{1,120})$#', $track) || !in_array($method, array('auto', 'zip', 'git'), true)) {
			return false;
		}
		$this->db->query('DELETE FROM '.MAIN_DB_PREFIX."mmidolimods_tracking WHERE entity = ".((int) $conf->entity)." AND module = '".$this->db->escape($module)."'");

		return (bool) $this->db->query('INSERT INTO '.MAIN_DB_PREFIX.'mmidolimods_tracking (entity, module, fk_repository, track, method) VALUES ('.((int) $conf->entity).", '".$this->db->escape($module)."', "
			.(null === $repoId ? 'NULL' : (int) $repoId).", '".$this->db->escape($track)."', '".$this->db->escape($method)."')");
	}

	/**
	 * The indexes of the repositories (cached), in the order of the repositories.
	 *
	 * @param DoliModsRepository[] $repositories Active repositories
	 * @param bool                 $refresh      Read them again
	 * @return array{0: array<int, array>, 1: array<int, string>} indexes, errors by repository
	 */
	public function indexes(array $repositories, $refresh = false)
	{
		$indexes = array();
		$errors = array();
		foreach ($repositories as $id => $repo) {
			$index = $repo->index($refresh);
			if (null === $index) {
				$errors[$id] = $repo->error;
				continue;
			}
			if ('' !== (string) $repo->error) {
				$errors[$id] = $repo->error; // read from an old cache
			}
			$indexes[$id] = $index;
		}

		return array($indexes, $errors);
	}

	/** @return array<string, string> the modules of the core of this Dolibarr, name => class */
	public static function coreModules()
	{
		$out = array();
		foreach ((array) glob(DOL_DOCUMENT_ROOT.'/core/modules/mod*.class.php') as $f) {
			$class = basename($f, '.class.php');
			$out[strtolower(substr($class, 3))] = $class;
		}

		return $out;
	}

	/**
	 * The whole picture: installed modules with their repository and the version they could move to, then
	 * the modules of the repositories that are not installed.
	 *
	 * @param DoliModsRepository[] $repositories Active repositories
	 * @param bool                 $refresh      Read the indexes again
	 * @return array{installed: array, available: array, errors: array<int, string>}
	 */
	public function overview(array $repositories, $refresh = false)
	{
		list($indexes, $errors) = $this->indexes($repositories, $refresh);
		$tracking = $this->tracking();
		$installed = $this->installed();
		$known = array();
		foreach ($installed as $name => &$m) {
			$t = isset($tracking[$name]) ? $tracking[$name] : array('fk_repository' => null, 'track' => '', 'method' => 'auto', 'installed_ref' => null);
			$pool = null !== $t['fk_repository'] && isset($indexes[$t['fk_repository']]) ? array($t['fk_repository'] => $indexes[$t['fk_repository']]) : $indexes;
			$match = DoliModsLogic::match(array('name' => $name, 'numero' => $m['numero'], 'class' => $m['class'], 'remote' => isset($m['git']['remote']) ? $m['git']['remote'] : null), $pool);
			$m['tracking'] = $t;
			$m['match'] = $match;
			$m['target'] = null;
			$m['update'] = false;
			if (null !== $match) {
				$known[$match['repository'].':'.$match['module']['name']] = true;
				$target = DoliModsLogic::target($match['module'], $t['track'], DOL_VERSION, PHP_VERSION);
				$m['target'] = $target;
				if (null !== $target) {
					if (null !== $target['version'] && '' !== $m['version']) {
						$m['update'] = DoliModsLogic::compareVersions($target['version'], $m['version']) > 0;
					}
					// a channel moves without changing its version: compare the commit when under git
					if (!$m['update'] && null !== $target['commit'] && isset($m['git']['commit']) && 0 !== strpos($m['git']['commit'], $target['commit'])) {
						$m['update'] = 'channel' === $target['kind'];
					}
					// installed from an archive: the commit it was built from is the one recorded at installation
					if (!$m['update'] && null === $m['git'] && null !== $target['commit'] && 'channel' === $target['kind']
						&& null !== $t['installed_ref'] && preg_match('/^[a-f0-9]{7,40}$/', $t['installed_ref'])
						&& 0 !== strpos($target['commit'], $t['installed_ref']) && 0 !== strpos($t['installed_ref'], $target['commit'])) {
						$m['update'] = true;
					}
				}
			}
		}
		unset($m);
		$available = array();
		foreach ($indexes as $id => $index) {
			foreach ($index['modules'] as $name => $mod) {
				if (isset($known[$id.':'.$name]) || isset($installed[$name])) {
					continue;
				}
				$available[] = array('repository' => $id, 'module' => $mod, 'target' => DoliModsLogic::defaultTarget($mod, DOL_VERSION, PHP_VERSION));
			}
		}

		return array('installed' => $installed, 'available' => $available, 'errors' => $errors);
	}

	/**
	 * The modules enabled in the database whose code is not there (an empty folder: a submodule never
	 * fetched; no folder: a module removed without being disabled). Their menus lead to missing pages.
	 *
	 * @return array<string, array{name: string, const: string, folder: string}> name => module, folder: empty|missing
	 */
	public function orphans()
	{
		global $conf;
		$known = array();
		foreach (dolGetModulesDirs() as $dir) {
			foreach ((array) glob(rtrim($dir, '/').'/mod*.class.php') as $file) {
				$known['MAIN_MODULE_'.strtoupper(preg_replace('/^mod/i', '', basename($file, '.class.php')))] = true;
			}
		}
		$enabled = array();
		$sql = "SELECT name FROM ".MAIN_DB_PREFIX."const WHERE name LIKE 'MAIN\\_MODULE\\_%' AND value = '1' AND entity IN (0, ".((int) $conf->entity).")";
		$res = $this->db->query($sql);
		while ($res && ($obj = $this->db->fetch_object($res))) {
			$enabled[(string) $obj->name] = true;
		}
		$out = array();
		foreach (array_keys($enabled) as $const) {
			if (isset($known[$const]) || !preg_match('/^MAIN_MODULE_[A-Z0-9]+$/', $const)) {
				continue; // a module that is there, or a part of one (MAIN_MODULE_X_TRIGGERS…)
			}
			$name = strtolower(substr($const, 12));
			$folder = 'missing';
			foreach (dolGetModulesDirs() as $dir) {
				// the modules dir is <root>/<module>/core/modules/: look for <root>/<module>
				$root = dirname(dirname(dirname(rtrim($dir, '/'))));
				if (is_dir($root.'/'.$name)) {
					$folder = 'empty';
				}
			}
			if ('missing' === $folder && isset($conf->file->dol_document_root)) {
				foreach ((array) $conf->file->dol_document_root as $root) {
					if (is_dir($root.'/'.$name)) {
						$folder = 'empty';
					}
				}
			}
			$out[$name] = array('name' => $name, 'const' => $const, 'folder' => $folder);
		}
		ksort($out);

		return $out;
	}

	/**
	 * Disables a module whose code is gone, as the core does when it disables one: its constants (and
	 * those of its parts), its menus, its boxes and its permissions. Its data (tables, documents) is kept.
	 *
	 * @param string $name Module name (lower case)
	 * @return bool
	 */
	public function disableOrphan($name)
	{
		global $conf;
		$orphans = $this->orphans();
		if (!isset($orphans[$name])) {
			return false;
		}
		$up = strtoupper($name);
		$e = (int) $conf->entity;
		// its constant and those of its parts (MAIN_MODULE_X_TRIGGERS…), by their exact names
		$consts = array();
		$res = $this->db->query("SELECT name FROM ".MAIN_DB_PREFIX."const WHERE name LIKE 'MAIN_MODULE_%' AND entity IN (0, ".$e.")");
		while ($res && ($obj = $this->db->fetch_object($res))) {
			if ($obj->name === 'MAIN_MODULE_'.$up || 0 === strpos($obj->name, 'MAIN_MODULE_'.$up.'_')) {
				$consts[] = "'".$this->db->escape($obj->name)."'";
			}
		}
		$this->db->begin();
		$sql = array(
			"DELETE FROM ".MAIN_DB_PREFIX."const WHERE name IN (".implode(', ', $consts).") AND entity IN (0, ".$e.")",
			"DELETE FROM ".MAIN_DB_PREFIX."menu WHERE module = '".$this->db->escape($name)."' AND entity = ".$e,
			"DELETE FROM ".MAIN_DB_PREFIX."boxes WHERE entity = ".$e." AND box_id IN (SELECT rowid FROM ".MAIN_DB_PREFIX."boxes_def WHERE file LIKE '%@".$this->db->escape($name)."')",
			"DELETE FROM ".MAIN_DB_PREFIX."boxes_def WHERE file LIKE '%@".$this->db->escape($name)."' AND entity = ".$e,
			"DELETE FROM ".MAIN_DB_PREFIX."user_rights WHERE entity = ".$e." AND fk_id IN (SELECT id FROM ".MAIN_DB_PREFIX."rights_def WHERE module = '".$this->db->escape($name)."' AND entity = ".$e.")",
			"DELETE FROM ".MAIN_DB_PREFIX."usergroup_rights WHERE entity = ".$e." AND fk_id IN (SELECT id FROM ".MAIN_DB_PREFIX."rights_def WHERE module = '".$this->db->escape($name)."' AND entity = ".$e.")",
			"DELETE FROM ".MAIN_DB_PREFIX."rights_def WHERE module = '".$this->db->escape($name)."' AND entity = ".$e,
		);
		foreach ($sql as $q) {
			if (!$this->db->query($q)) {
				$this->db->rollback();

				return false;
			}
		}
		$this->db->commit();

		return true;
	}

	/**
	 * The version announced by the url_last_version of a module (a plain version number, the mechanism of Dolibarr).
	 *
	 * @param string $url URL declared by the descriptor
	 * @return string|null
	 */
	public static function lastVersionFromUrl($url)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
		$r = getURLContent($url, 'GET', '', 1, array(), array('http', 'https'), 0);
		if (!empty($r['curl_error_no']) || 200 !== (int) $r['http_code']) {
			return null;
		}
		$v = trim((string) $r['content']);

		return preg_match('/^v?\d+(\.\d+){0,3}([.-][a-z0-9]+)?$/i', $v) ? $v : null;
	}

	/**
	 * Reactivates a module the way the reload of Dolibarr does: its tables, menus, rights and constants are
	 * declared again for the version installed (the setup of the module is kept).
	 *
	 * @param string $name Name of the module
	 * @return array{ok: bool, errors: string[]}
	 */
	public function reactivate($name)
	{
		$installed = $this->installed();
		if (!isset($installed[$name]) || !$installed[$name]['enabled']) {
			return array('ok' => false, 'errors' => array('MMIDoliModsErrorNotEnabled'));
		}
		$value = $installed[$name]['class'];
		$res = unActivateModule($value, 0, 'newboxdefonly');
		if (!empty($res)) {
			return array('ok' => false, 'errors' => array((string) $res));
		}
		$r = activateModule($value, 0, 1, 'acceptredirect');
		$errors = isset($r['errors']) ? array_filter((array) $r['errors']) : array();

		return array('ok' => empty($errors), 'errors' => array_values($errors));
	}
}
