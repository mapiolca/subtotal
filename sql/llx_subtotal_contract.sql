-- Structural annotations only. Both boundaries refer to native contract lines.
CREATE TABLE llx_subtotal_contract (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer NOT NULL DEFAULT 1,
	fk_contrat integer NOT NULL,
	fk_first integer NOT NULL,
	fk_last integer NOT NULL,
	depth integer NOT NULL,
	label text NOT NULL
) ENGINE=innodb;
