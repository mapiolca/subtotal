ALTER TABLE llx_subtotal_contract ADD INDEX idx_st_contract (entity, fk_contrat);
ALTER TABLE llx_subtotal_contract ADD INDEX idx_st_first (fk_first);
ALTER TABLE llx_subtotal_contract ADD INDEX idx_st_last (fk_last);
