-- Ranges use two native line IDs. For independent card rows fk_first = 0,
-- fk_last identifies the preceding service (0 before the first) and depth
-- uses the Subtotal quantity convention. No native service is created.
CREATE TABLE llx_subtotal_contract (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer NOT NULL DEFAULT 1,
	fk_contrat integer NOT NULL,
	fk_first integer NOT NULL,
	fk_last integer NOT NULL,
	depth integer NOT NULL,
	label text NOT NULL
) ENGINE=innodb;
