-- Additive guards only. Existing catalog binding rows and schemas are unchanged.
-- Apply once, before enabling prospective initial-binding writers.
CREATE TRIGGER nb_program_binding_no_update BEFORE UPDATE ON NB_UndergraduateProgramCatalogBinding
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Program catalog binding evidence is append-only';
CREATE TRIGGER nb_program_binding_no_delete BEFORE DELETE ON NB_UndergraduateProgramCatalogBinding
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Program catalog binding evidence is append-only';
