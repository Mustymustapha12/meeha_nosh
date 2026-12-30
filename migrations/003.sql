ALTER TABLE credits ADD tax DECIMAL(16,0) NOT NULL DEFAULT 0;
ALTER TABLE docs ADD plan_id INT UNIQUE, ADD FOREIGN KEY(plan_id) REFERENCES docs(id);
CREATE TABLE allocations(
 id INT AUTO_INCREMENT PRIMARY KEY,
 incoming INT NOT NULL,
 outgoing INT NOT NULL,
 qty BIGINT NOT NULL CHECK(qty>0),
 UNIQUE(incoming,outgoing),
 FOREIGN KEY(incoming) REFERENCES moves(id),
 FOREIGN KEY(outgoing) REFERENCES moves(id)
);
-- Reconstruct earlier unassigned physical issues in arrival order.
CREATE TEMPORARY TABLE ranges_in AS
SELECT id,item,qty,SUM(qty) OVER(PARTITION BY item ORDER BY id) AS endpoint FROM moves WHERE qty>0;
CREATE TEMPORARY TABLE ranges_out AS
SELECT id,item,-qty AS qty,SUM(-qty) OVER(PARTITION BY item ORDER BY id) AS endpoint FROM moves WHERE qty<0;
INSERT INTO allocations(incoming,outgoing,qty)
SELECT i.id,o.id,LEAST(i.endpoint,o.endpoint)-GREATEST(i.endpoint-i.qty,o.endpoint-o.qty)
FROM ranges_in i JOIN ranges_out o ON i.item=o.item AND i.endpoint>o.endpoint-o.qty AND o.endpoint>i.endpoint-i.qty;
DROP TEMPORARY TABLE ranges_in,ranges_out;
