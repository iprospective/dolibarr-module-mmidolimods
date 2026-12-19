-- Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
-- GPL v3 or later.

ALTER TABLE llx_mmidolimods_tracking ADD UNIQUE INDEX uk_mmidolimods_tracking (entity, module);
