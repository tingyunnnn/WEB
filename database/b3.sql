CREATE TABLE IF NOT EXISTS member_points_accounts (
    member_id INT UNSIGNED NOT NULL,
    balance INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (member_id),
    CONSTRAINT fk_points_account_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE RESTRICT,
    CONSTRAINT chk_points_balance CHECK (balance >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- statement
CREATE TABLE IF NOT EXISTS member_points_ledger (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    member_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(20) NOT NULL,
    points_delta INT NOT NULL,
    balance_after INT UNSIGNED NOT NULL,
    note VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_points_order_event (order_id, event_type),
    KEY idx_points_ledger_member (member_id, created_at, id),
    CONSTRAINT fk_points_ledger_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE RESTRICT,
    CONSTRAINT fk_points_ledger_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
    CONSTRAINT chk_points_event_type CHECK (event_type COLLATE utf8mb4_0900_as_cs IN ('earn', 'redeem', 'reversal')),
    CONSTRAINT chk_points_delta_nonzero CHECK (points_delta <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
