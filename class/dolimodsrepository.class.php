<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/dolimodsrepository.class.php
 * \ingroup mmidolimods
 * \brief   A repository of modules: its URL, its key (kept encrypted), its index read and cached.
 */
require_once __DIR__.'/dolimodslogic.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';

/**
 * Repository of modules (table llx_mmidolimods_repository).
 */
class DoliModsRepository
{
	/** @var DoliDB */
	public $db;
	/** @var int */
	public $id;
	/** @var string */
	public $label = '';
	/** @var string */
	public $url = '';
	/** @var string key in clear, only in memory */
	public $apikey = '';
	/** @var int */
	public $active = 1;
	/** @var int */
	public $position = 0;
	/** @var int|null */
	public $last_fetch;
	/** @var string|null ok, error */
	public $last_status;
	/** @var string|null */
	public $last_error;
	/** @var int|null */
	public $nb_modules;
	/** @var string */
	public $error = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @param bool $activeOnly Only the active ones
	 * @return DoliModsRepository[] by position
	 */
	public static function fetchAll($db, $activeOnly = false)
	{
		global $conf;
		$out = array();
		$sql = 'SELECT rowid FROM '.MAIN_DB_PREFIX.'mmidolimods_repository WHERE entity = '.((int) $conf->entity).($activeOnly ? ' AND active = 1' : '').' ORDER BY position, rowid';
		$res = $db->query($sql);
		if ($res) {
			while ($o = $db->fetch_object($res)) {
				$r = new self($db);
				if ($r->fetch($o->rowid) > 0) {
					$out[$r->id] = $r;
				}
			}
		}

		return $out;
	}

	/**
	 * @param int $id Id
	 * @return int 1 found, 0 not found, -1 error
	 */
	public function fetch($id)
	{
		global $conf;
		$sql = 'SELECT rowid, label, url, apikey, active, position, last_fetch, last_status, last_error, nb_modules FROM '.MAIN_DB_PREFIX.'mmidolimods_repository WHERE rowid = '.((int) $id).' AND entity = '.((int) $conf->entity);
		$res = $this->db->query($sql);
		if (!$res) {
			$this->error = $this->db->lasterror();

			return -1;
		}
		$o = $this->db->fetch_object($res);
		if (!$o) {
			return 0;
		}
		$this->id = (int) $o->rowid;
		$this->label = (string) $o->label;
		$this->url = (string) $o->url;
		$this->apikey = '' !== (string) $o->apikey ? (string) dolDecrypt($o->apikey) : '';
		$this->active = (int) $o->active;
		$this->position = (int) $o->position;
		$this->last_fetch = $this->db->jdate($o->last_fetch);
		$this->last_status = $o->last_status;
		$this->last_error = $o->last_error;
		$this->nb_modules = null === $o->nb_modules ? null : (int) $o->nb_modules;

		return 1;
	}

	/**
	 * Creates or updates the repository.
	 *
	 * @return int id, or -1
	 */
	public function save()
	{
		global $conf;
		if (!preg_match('#^https?://[^\s]+$#i', $this->url) || '' === trim($this->label)) {
			$this->error = 'MMIDoliModsErrorRepository';

			return -1;
		}
		$key = '' !== $this->apikey ? "'".$this->db->escape(dolEncrypt($this->apikey))."'" : 'NULL';
		if (empty($this->id)) {
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'mmidolimods_repository (entity, label, url, apikey, active, position, datec) VALUES ('
				.((int) $conf->entity).", '".$this->db->escape($this->label)."', '".$this->db->escape($this->url)."', ".$key.', '.((int) $this->active).', '.((int) $this->position).", '".$this->db->idate(dol_now())."')";
		} else {
			$sql = 'UPDATE '.MAIN_DB_PREFIX."mmidolimods_repository SET label = '".$this->db->escape($this->label)."', url = '".$this->db->escape($this->url)."', apikey = ".$key
				.', active = '.((int) $this->active).', position = '.((int) $this->position).' WHERE rowid = '.((int) $this->id).' AND entity = '.((int) $conf->entity);
		}
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();

			return -1;
		}
		if (empty($this->id)) {
			$this->id = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'mmidolimods_repository');
		}
		$this->forgetCache();

		return $this->id;
	}

	/**
	 * @return int 1 or -1
	 */
	public function delete()
	{
		global $conf;
		$this->forgetCache();
		if (!$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.'mmidolimods_repository WHERE rowid = '.((int) $this->id).' AND entity = '.((int) $conf->entity))) {
			$this->error = $this->db->lasterror();

			return -1;
		}

		return 1;
	}

	/**
	 * @return string file of the cached index
	 */
	private function cacheFile()
	{
		global $conf;

		return $conf->mmidolimods->dir_output.'/cache/repository-'.((int) $this->id).'.json';
	}

	/**
	 * @return void
	 */
	public function forgetCache()
	{
		if (!empty($this->id) && is_file($this->cacheFile())) {
			@unlink($this->cacheFile());
		}
	}

	/**
	 * Headers sent to the repository: the key, only to the host of the index.
	 *
	 * @param string $url URL requested
	 * @return string[]
	 */
	public function headersFor($url)
	{
		$h = array('Accept: application/json', 'User-Agent: Dolibarr-MMIDoliMods/'.DOL_VERSION);
		if ('' !== $this->apikey && strtolower((string) parse_url($url, PHP_URL_HOST)) === strtolower((string) parse_url($this->url, PHP_URL_HOST))) {
			$h[] = 'Authorization: Bearer '.$this->apikey;
		}

		return $h;
	}

	/**
	 * The index of the repository: from the cache while it is fresh, else read again.
	 *
	 * @param bool $refresh Read it again whatever the cache
	 * @return array|null parsed index (DoliModsLogic::parseIndex), null on error ($this->error)
	 */
	public function index($refresh = false)
	{
		$file = $this->cacheFile();
		$hours = max(0, (int) getDolGlobalString('MMIDOLIMODS_CACHE_HOURS', '6'));
		if (!$refresh && is_file($file) && filemtime($file) > time() - $hours * 3600) {
			try {
				return DoliModsLogic::parseIndex(file_get_contents($file));
			} catch (InvalidArgumentException $e) {
				// a broken cache is read again below
			}
		}
		$local = getDolGlobalInt('MMIDOLIMODS_ALLOW_LOCAL_URL') ? 2 : 0; // a repository on the local network (tests)
		// with a key, no redirection is followed: it would carry the key to another host
		$r = getURLContent($this->url, 'GET', '', '' === $this->apikey ? 1 : 0, $this->headersFor($this->url), array('https', 'http'), $local);
		$status = 'error';
		$error = null;
		$index = null;
		if (empty($r['curl_error_no']) && 200 === (int) $r['http_code']) {
			try {
				$index = DoliModsLogic::parseIndex($r['content']);
				dol_mkdir(dirname($file));
				file_put_contents($file, $r['content']);
				$status = 'ok';
			} catch (InvalidArgumentException $e) {
				$error = $e->getMessage();
			}
		} else {
			$error = !empty($r['curl_error_no']) ? $r['curl_error_msg'] : 'HTTP '.$r['http_code'];
		}
		$this->db->query('UPDATE '.MAIN_DB_PREFIX."mmidolimods_repository SET last_fetch = '".$this->db->idate(dol_now())."', last_status = '".$status."', last_error = "
			.(null === $error ? 'NULL' : "'".$this->db->escape(dol_trunc($error, 500, 'right', 'UTF-8', 1))."'").', nb_modules = '.(null === $index ? 'nb_modules' : count($index['modules'])).' WHERE rowid = '.((int) $this->id));
		$this->last_status = $status;
		$this->last_error = $error;
		if (null === $index) {
			$this->error = (string) $error;
			// an old cache is better than nothing
			if (is_file($file)) {
				try {
					return DoliModsLogic::parseIndex(file_get_contents($file));
				} catch (InvalidArgumentException $e) {
					return null;
				}
			}

			return null;
		}
		$this->nb_modules = count($index['modules']);

		return $index;
	}
}
