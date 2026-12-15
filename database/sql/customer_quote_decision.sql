-- Guests have no UPDATE rights on quotes or tickets (row-level security). This function is the only door:
-- it can change one SENT quote to approved or declined, and nothing else.
-- The app checks the customer's phone number before calling it.
CREATE OR REPLACE FUNCTION fn_customer_decide_quote(p_ticket_id bigint, p_decision text) RETURNS boolean
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_labor numeric(10,2);
BEGIN
    IF app_role() IS NULL OR p_decision NOT IN ('approved', 'declined') THEN
        RETURN FALSE;
    END IF;

    UPDATE quotes SET status = p_decision, decided_by_customer = TRUE, decided_by = NULL,
                      decided_at = NOW(), updated_at = NOW()
    WHERE ticket_id = p_ticket_id AND status = 'sent'
    RETURNING labor_cost INTO v_labor;

    IF NOT FOUND THEN
        RETURN FALSE;
    END IF;

    IF p_decision = 'approved' THEN
        UPDATE tickets SET labor_cost = v_labor, updated_at = NOW() WHERE id = p_ticket_id;
    END IF;

    RETURN TRUE;
END;
$$;

REVOKE ALL ON FUNCTION fn_customer_decide_quote(bigint, text) FROM PUBLIC;

DO $$
BEGIN
    IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'repair_app') THEN
        GRANT EXECUTE ON FUNCTION fn_customer_decide_quote(bigint, text) TO repair_app;
    END IF;
END
$$;
