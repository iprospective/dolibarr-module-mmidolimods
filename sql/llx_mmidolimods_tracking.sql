-- Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
-- GPL v3 or later. What each module follows: its repository, the version line (stable, a channel,
-- a fixed ref) and how it is installed.

CREATE TABLE llx_mmidolimods_tracking (
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	module varchar(64) NOT NULL,
	fk_repository integer,
	track varchar(128) DEFAULT 'stable' NOT NULL,
	method varchar(8) DEFAULT 'auto' NOT NULL,
	installed_version varchar(64),
	installed_ref varchar(128),
	installed_at datetime,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
