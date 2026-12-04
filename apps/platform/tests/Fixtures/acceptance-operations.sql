WITH payroll AS (
 SELECT r.id,r.status,r.prepared_by,r.approved_by,r.approved_at,r.employee_count,
 r.gross_minor,r.deduction_minor,r.net_minor,p.currency,
 count(e.id) AS entries,COALESCE(sum(e.gross_minor),0) AS gross,
 COALESCE(sum(e.deduction_minor),0) AS deductions,COALESCE(sum(e.net_minor),0) AS net,
 count(e.id) FILTER (WHERE em.id IS NULL OR em.institution_id IS DISTINCT FROM r.institution_id
 OR e.gross_minor<0 OR e.deduction_minor<0 OR e.net_minor<0 OR e.net_minor<>e.gross_minor-e.deduction_minor) AS entry_errors,
 p.id IS NULL OR p.institution_id IS DISTINCT FROM r.institution_id AS period_error
 FROM payroll_runs r LEFT JOIN payroll_periods p ON p.id=r.payroll_period_id
 LEFT JOIN payroll_entries e ON e.payroll_run_id=r.id LEFT JOIN employees em ON em.id=e.employee_id
 GROUP BY r.id,p.id
), stock AS (
 SELECT i.id,i.quantity_on_hand,i.reorder_level,i.unit_code,
 count(m.id) AS movements,
 COALESCE(sum(CASE WHEN m.movement_type IN ('receipt','return','positive_adjustment') THEN m.quantity
 WHEN m.movement_type IN ('issue','transfer_out','negative_adjustment') THEN -m.quantity ELSE 0 END),0) AS delta,
 count(m.id) FILTER (WHERE m.quantity<=0 OR m.balance_after<0 OR m.posted_by IS NULL OR
 m.movement_type NOT IN ('receipt','return','positive_adjustment','issue','transfer_out','negative_adjustment')) AS movement_errors
 FROM inventory_items i LEFT JOIN inventory_movements m ON m.inventory_item_id=i.id GROUP BY i.id
), loan_counts AS (
 SELECT i.id,i.status,count(l.id) FILTER (WHERE l.status IN ('issued','overdue')) AS open_count
 FROM library_items i LEFT JOIN library_loans l ON l.library_item_id=i.id GROUP BY i.id
)
SELECT jsonb_build_object(
 'employees',(SELECT count(*) FROM employees),
 'active_employees',(SELECT count(*) FROM employees WHERE status='active'),
 'pending_leave',(SELECT count(*) FROM employee_leave_requests WHERE status='pending'),
 'approved_leave',(SELECT count(*) FROM employee_leave_requests WHERE status='approved'),
 'approved_leave_minutes',(SELECT COALESCE(sum(requested_minutes),0)::text FROM employee_leave_requests WHERE status='approved'),
 'leave_errors',(SELECT count(*) FROM employee_leave_requests l LEFT JOIN employees e ON e.id=l.employee_id
 WHERE e.id IS NULL OR l.ends_on<l.starts_on OR l.requested_minutes<=0 OR
 (l.status='approved' AND (l.requested_minutes>l.balance_snapshot_minutes OR l.requested_by IS NULL
 OR l.decided_by IS NULL OR l.requested_by=l.decided_by OR l.decided_at IS NULL))),
 'payroll_review',(SELECT count(*) FROM payroll WHERE status IN ('prepared','review_ready')),
 'approved_payroll_runs',(SELECT count(*) FROM payroll WHERE status='approved'),
 'approved_payroll_entries',(SELECT COALESCE(sum(entries),0) FROM payroll WHERE status='approved'),
 'payroll_totals',(SELECT COALESCE(jsonb_object_agg(currency,totals),'{}'::jsonb) FROM (
 SELECT currency,jsonb_build_object('gross_minor',sum(gross)::text,'deduction_minor',sum(deductions)::text,'net_minor',sum(net)::text) AS totals
 FROM payroll WHERE status='approved' AND currency IS NOT NULL GROUP BY currency) x),
 'payroll_errors',(SELECT count(*) FROM payroll WHERE period_error OR entry_errors<>0 OR entries<>employee_count
 OR gross<>gross_minor OR deductions<>deduction_minor OR net<>net_minor OR net<>gross-deductions
 OR (status='approved' AND (entries=0 OR prepared_by IS NULL OR approved_by IS NULL OR prepared_by=approved_by OR approved_at IS NULL))),
 'library_items',(SELECT count(*) FROM library_items),
 'open_loans',(SELECT count(*) FROM library_loans WHERE status IN ('issued','overdue')),
 'returned_loans',(SELECT count(*) FROM library_loans WHERE status='returned'),
 'loan_errors',(SELECT count(*) FROM library_loans l LEFT JOIN library_items i ON i.id=l.library_item_id
 LEFT JOIN students s ON l.borrower_type='student' AND s.id=l.borrower_id
 LEFT JOIN employees e ON l.borrower_type='employee' AND e.id=l.borrower_id
 WHERE i.id IS NULL OR l.due_at<=l.issued_at OR l.issued_by IS NULL
 OR (l.borrower_type='student' AND s.id IS NULL) OR (l.borrower_type='employee' AND e.id IS NULL)
 OR (l.status IN ('issued','overdue') AND l.returned_at IS NOT NULL)
 OR (l.status IN ('returned','damaged','lost','withdrawn') AND
 (l.returned_at IS NULL OR l.returned_at<l.issued_at OR l.returned_by IS NULL OR l.condition_in_checksum IS NULL))),
 'library_state_errors',(SELECT count(*) FROM loan_counts WHERE open_count>1 OR (status='on_loan') IS DISTINCT FROM (open_count=1)),
 'loan_fines_minor',(SELECT COALESCE(sum(fine_minor),0)::text FROM library_loans),
 'inventory_items',(SELECT count(*) FROM inventory_items),
 'below_reorder',(SELECT count(*) FROM inventory_items WHERE quantity_on_hand<=reorder_level),
 'inventory_movements',(SELECT count(*) FROM inventory_movements),
 'inventory_receipts',(SELECT count(*) FROM inventory_movements WHERE movement_type='receipt'),
 'inventory_issues',(SELECT count(*) FROM inventory_movements WHERE movement_type='issue'),
 'stock_by_unit',(SELECT COALESCE(jsonb_object_agg(unit_code,totals),'{}'::jsonb) FROM (
 SELECT unit_code,jsonb_build_object('quantity',sum(quantity_on_hand)::text,'net_movement',sum(delta)::text) AS totals
 FROM stock GROUP BY unit_code) x),
 'stock_errors',(SELECT count(*) FROM stock WHERE quantity_on_hand<0 OR movement_errors<>0 OR quantity_on_hand<>delta)
)::text;
