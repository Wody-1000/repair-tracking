-- Row-level security and privileges for quotes.
-- Run by migration 2026_12_14_000013_create_quotes_tables.php.
--
-- Staff can read every quote. The public status page can read only quotes that were sent to the customer.
-- Only admin and front desk write quotes, and items can change only while the quote is a draft.
-- Quotes never touch stock: stock moves only when a part is added to ticket_parts.

ALTER TABLE quotes ENABLE ROW LEVEL SECURITY;

CREATE POLICY quotes_select ON quotes FOR SELECT
    USING (app_role() IN ('admin', 'technician', 'front_desk') OR (app_role() = 'public' AND status <> 'draft'));
CREATE POLICY quotes_insert ON quotes FOR INSERT
    WITH CHECK (app_role() IN ('admin', 'front_desk'));
CREATE POLICY quotes_update ON quotes FOR UPDATE
    USING (app_role() IN ('admin', 'front_desk'))
    WITH CHECK (app_role() IN ('admin', 'front_desk'));

ALTER TABLE quote_items ENABLE ROW LEVEL SECURITY;

-- The subquery is itself filtered by quotes_select, so the public sees items of sent quotes only
CREATE POLICY quote_items_select ON quote_items FOR SELECT
    USING (app_role() IS NOT NULL AND EXISTS (SELECT 1 FROM quotes q WHERE q.id = quote_items.quote_id));
CREATE POLICY quote_items_insert ON quote_items FOR INSERT
    WITH CHECK (app_role() IN ('admin', 'front_desk')
        AND EXISTS (SELECT 1 FROM quotes q WHERE q.id = quote_items.quote_id AND q.status = 'draft'));
CREATE POLICY quote_items_delete ON quote_items FOR DELETE
    USING (app_role() IN ('admin', 'front_desk')
        AND EXISTS (SELECT 1 FROM quotes q WHERE q.id = quote_items.quote_id AND q.status = 'draft'));

-- Part names for the public quote. The parts table stays closed to guests (RLS);
-- this view exposes only the names of parts that are on a quote already sent to a customer.
CREATE VIEW v_quote_item_names AS
SELECT i.id, i.quote_id, p.name
FROM quote_items i
JOIN quotes q ON q.id = i.quote_id AND q.status <> 'draft'
JOIN parts p ON p.id = i.part_id
WHERE app_role() IS NOT NULL;

-- If the limited roles already exist, give them access. (If they do not, roles.sql does it later.)
DO $$
BEGIN
    IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'repair_app') THEN
        GRANT SELECT, INSERT, UPDATE, DELETE ON quotes, quote_items TO repair_app;
        GRANT SELECT ON v_quote_item_names TO repair_app;
        GRANT USAGE, SELECT ON SEQUENCE quotes_id_seq, quote_items_id_seq TO repair_app;
    END IF;
    IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'repair_readonly') THEN
        GRANT SELECT ON quotes, quote_items, v_quote_item_names TO repair_readonly;
        CREATE POLICY readonly_select ON quotes FOR SELECT TO repair_readonly USING (true);
        CREATE POLICY readonly_select ON quote_items FOR SELECT TO repair_readonly USING (true);
    END IF;
END
$$;
