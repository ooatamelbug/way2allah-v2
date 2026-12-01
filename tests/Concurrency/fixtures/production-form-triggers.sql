-- Production-form category triggers (final verification, D39). The owner's production check of 2026-11-25
-- (khotab-multi-author-material-investigation.md §B1) found exactly six triggers with NULL-safe UPDATE triggers;
-- the local `olddb` structure (legacy-structure.sql) has `IF OLD.cat <> NEW.cat`. The restored Phase 1 harness used
-- the production form, so the disposable database is given it here. The exact production text is not recorded;
-- `NOT (OLD.cat <=> NEW.cat)` is the NULL-safe equivalent. The DELETE triggers and fk_khotab_category are unchanged.
DROP TRIGGER IF EXISTS trg_khotab_after_update;
DROP TRIGGER IF EXISTS trg_series_after_update;
DELIMITER ;;
CREATE TRIGGER trg_khotab_after_update AFTER UPDATE ON nuke_islamic_khotab FOR EACH ROW
BEGIN
    IF NOT (OLD.cat <=> NEW.cat) THEN
        CALL sync_khotab_categories(NEW.id, NEW.cat);
    END IF;
END ;;
CREATE TRIGGER trg_series_after_update AFTER UPDATE ON nuke_islamic_series FOR EACH ROW
BEGIN
    IF NOT (OLD.cat <=> NEW.cat) THEN
        CALL sync_series_categories(NEW.id, NEW.cat);
    END IF;
END ;;
DELIMITER ;
