START TRANSACTION;

DELETE FROM market_price_current
WHERE source = 'esi-jita-4-4';

SELECT ROW_COUNT() AS deleted_undepth_jita_rows;

UPDATE appraisal_payout_rules AS rules
INNER JOIN worker_pi AS pi_items ON pi_items.type_id = rules.type_id
SET rules.payout_percent = 85.00,
    rules.updated_at = CURRENT_TIMESTAMP
WHERE rules.payout_percent = 102.00;

SELECT ROW_COUNT() AS pi_payout_rules_updated;

COMMIT;
