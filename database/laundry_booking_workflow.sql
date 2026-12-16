-- Run once against lavadera_db to enable service-first booking and onsite order tracking.
ALTER TABLE laundry_orders
    MODIFY weight_load DECIMAL(8,2) NULL,
    MODIFY total_price DECIMAL(10,2) NULL,
    ADD COLUMN IF NOT EXISTS delivery_method ENUM('Pickup','Delivery') NOT NULL DEFAULT 'Pickup' AFTER order_status,
    ADD COLUMN IF NOT EXISTS delivery_address TEXT NULL AFTER delivery_method,
    ADD COLUMN IF NOT EXISTS washer_machine_id INT(11) NULL AFTER delivery_address,
    ADD COLUMN IF NOT EXISTS dryer_machine_id INT(11) NULL AFTER washer_machine_id,
    ADD COLUMN IF NOT EXISTS needs_washer TINYINT(1) NOT NULL DEFAULT 1 AFTER dryer_machine_id,
    ADD COLUMN IF NOT EXISTS needs_dryer TINYINT(1) NOT NULL DEFAULT 1 AFTER needs_washer,
    ADD COLUMN IF NOT EXISTS needs_folding TINYINT(1) NOT NULL DEFAULT 0 AFTER needs_dryer,
    ADD COLUMN IF NOT EXISTS queue_lane VARCHAR(32) NULL AFTER needs_folding,
    ADD COLUMN IF NOT EXISTS queue_position INT(11) NULL AFTER queue_lane,
    ADD COLUMN IF NOT EXISTS confirmed_at DATETIME NULL AFTER queue_position,
    ADD COLUMN IF NOT EXISTS customer_request VARCHAR(500) NULL,
    ADD COLUMN IF NOT EXISTS feedback_rating TINYINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS feedback_comment VARCHAR(300) NULL,
    ADD COLUMN IF NOT EXISTS feedback_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS feedback_prompt_dismissed_at DATETIME NULL,
    ADD KEY IF NOT EXISTS idx_laundry_orders_queue (order_status, queue_lane, queue_position, created_at),
    ADD KEY IF NOT EXISTS idx_laundry_orders_washer (washer_machine_id),
    ADD KEY IF NOT EXISTS idx_laundry_orders_dryer (dryer_machine_id);

ALTER TABLE washing_machines
    ADD COLUMN IF NOT EXISTS sensor_last_seen_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS sensor_vibration_active TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS cycle_started_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS cycle_finished_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS estimated_cycle_minutes SMALLINT UNSIGNED NULL;

UPDATE laundry_orders o
JOIN services s ON s.service_id=o.service_id
LEFT JOIN washing_machines m ON m.machine_id=o.machine_id
SET o.needs_washer=CASE WHEN LOWER(s.service_name) LIKE '%wash%' THEN 1 ELSE 0 END,
    o.needs_dryer=CASE WHEN LOWER(s.service_name) LIKE '%dry%' THEN 1 ELSE 0 END,
    o.needs_folding=CASE WHEN LOWER(s.service_name) LIKE '%fold%' THEN 1 ELSE 0 END,
    o.washer_machine_id=CASE WHEN LOWER(s.service_name) LIKE '%wash%' THEN o.machine_id ELSE NULL END,
    o.dryer_machine_id=CASE WHEN LOWER(s.service_name) LIKE '%dry%' THEN o.machine_id ELSE NULL END;

-- All physical units can now perform both washing and drying.
UPDATE washing_machines SET machine_type='Washer/Dryer';

-- Keep one physical machine assigned through both processing stages.
UPDATE laundry_orders SET dryer_machine_id=washer_machine_id
WHERE needs_washer=1 AND needs_dryer=1 AND washer_machine_id IS NOT NULL;
UPDATE laundry_orders SET machine_id=COALESCE(washer_machine_id,dryer_machine_id)
WHERE washer_machine_id IS NOT NULL OR dryer_machine_id IS NOT NULL;
UPDATE laundry_orders SET queue_lane='Machine'
WHERE queue_position IS NOT NULL;
UPDATE laundry_orders SET queue_lane=CONCAT('Machine:',machine_id)
WHERE machine_id IS NOT NULL AND order_status NOT IN ('Completed','Cancelled');
UPDATE laundry_orders o
JOIN (
    SELECT order_id, ROW_NUMBER() OVER (PARTITION BY machine_id ORDER BY created_at,order_id) queue_rank
    FROM laundry_orders
    WHERE machine_id IS NOT NULL AND order_status NOT IN ('Completed','Cancelled')
) ranked ON ranked.order_id=o.order_id
SET o.queue_position=ranked.queue_rank;
UPDATE washing_machines m
SET m.status='Available',m.cycle_started_at=NULL,m.cycle_finished_at=NULL
WHERE m.status='In Use' AND NOT EXISTS (
    SELECT 1 FROM laundry_orders o
    WHERE o.machine_id=m.machine_id AND o.order_status IN ('Washing','Drying')
);

-- Match the current Lavadera weight-based service rates.
UPDATE services SET price=60.00,pricing_unit='per_kg'
WHERE service_name='Wash, Dry and Fold' AND laundry_category='clothes_pillowcases';
UPDATE services SET price=70.00,pricing_unit='per_kg'
WHERE service_name='Wash, Dry and Fold' AND laundry_category='blankets_comforters_bedcovers';
UPDATE services SET price=50.00,pricing_unit='per_kg'
WHERE service_name='Wash and Dry' AND laundry_category='clothes_pillowcases';
UPDATE services SET price=60.00,pricing_unit='per_kg'
WHERE service_name='Wash and Dry' AND laundry_category='blankets_comforters_bedcovers';
UPDATE services SET price=25.00,pricing_unit='per_kg'
WHERE service_name='Dry Only';

CREATE TABLE IF NOT EXISTS laundry_order_addons (
    order_addon_id INT(11) NOT NULL AUTO_INCREMENT,
    order_id INT(11) NOT NULL,
    addon_id INT(11) NULL,
    addon_name VARCHAR(120) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (order_addon_id),
    KEY idx_laundry_order_addons_order (order_id),
    CONSTRAINT fk_laundry_order_addons_order FOREIGN KEY (order_id) REFERENCES laundry_orders(order_id) ON DELETE CASCADE,
    CONSTRAINT fk_laundry_order_addons_addon FOREIGN KEY (addon_id) REFERENCES service_addons(addon_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Use the shop's Beko machine naming consistently.
UPDATE washing_machines SET machine_name=CONCAT('Beko ',LPAD(machine_id,2,'0')) WHERE machine_id BETWEEN 1 AND 4;
