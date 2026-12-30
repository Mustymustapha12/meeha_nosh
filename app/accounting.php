<?php
function totalOf($sql,...$params){return (int)(array_values(one($sql,...$params))[0]??0);}
function summary($a,$b,$method=''){
$period=[$a,$b];
$sale=" FROM docs d JOIN history h ON h.doc=d.id AND invoice IS NOT NULL WHERE h.day BETWEEN ? AND ?";
$rev=totalOf("SELECT SUM(total-tax)".$sale,...$period);
$cogs=totalOf("SELECT SUM(cost)".$sale,...$period);
$expense=-totalOf("SELECT SUM(amount) FROM cash c JOIN docs d ON d.id=c.doc WHERE d.kind='Expense' AND c.day BETWEEN ? AND ?",...$period);
$loss=-totalOf("SELECT SUM(amount) FROM moves WHERE reason IN ('Expired','Damaged','Wastage','Decrease') AND day BETWEEN ? AND ?",...$period);
$payments=totalOf("SELECT SUM(amount) FROM cash c JOIN docs d ON d.id=c.doc WHERE kind='Order' AND c.day BETWEEN ? AND ?",...$period);
$cash=" FROM cash c JOIN docs d ON d.id=c.doc WHERE (?='' OR method=?) AND ";
$opening=totalOf("SELECT SUM(amount)".$cash."(c.day<? OR (kind='Opening' AND c.day BETWEEN ? AND ?))",$method,$method,$a,$a,$b);
$in=totalOf("SELECT SUM(amount)".$cash."kind!='Opening' AND amount>0 AND c.day BETWEEN ? AND ?",$method,$method,$a,$b);
$out=-totalOf("SELECT SUM(amount)".$cash."amount<0 AND c.day BETWEEN ? AND ?",$method,$method,$a,$b);
$balance=totalOf("SELECT SUM(total-COALESCE((SELECT SUM(amount) FROM cash WHERE doc=d.id AND day<=?),0)) FROM docs d WHERE kind='Order' AND day<=? AND NOT EXISTS(SELECT 1 FROM history WHERE doc=d.id AND status='Cancelled' AND day<=?)",$b,$b,$b);
$net=$rev-$cogs-$expense-$loss;
return ['Revenue'=>$rev,'Payments'=>$payments,'Expenses'=>$expense,'Net profit'=>$net,'Cost of goods sold'=>$cogs,'Gross profit'=>$rev-$cogs,'Stock losses'=>$loss,'Outstanding'=>$balance,'Stock value'=>totalOf('SELECT SUM(amount) FROM moves WHERE day<=?',$b),'Purchases'=>totalOf("SELECT SUM(total) FROM docs WHERE kind='Purchase' AND day BETWEEN ? AND ?",...$period),'Opening cash'=>$opening,'Cash in'=>$in,'Cash out'=>$out,'Closing cash'=>$opening+$in-$out,'Orders #'=>totalOf("SELECT COUNT(*) FROM docs WHERE kind='Order' AND day BETWEEN ? AND ?",...$period),'Fulfilled #'=>totalOf("SELECT COUNT(*) FROM history WHERE invoice IS NOT NULL AND day BETWEEN ? AND ?",...$period),'Produced #'=>totalOf("SELECT SUM(qty)/1000 FROM docs WHERE kind='Production' AND day BETWEEN ? AND ?",...$period),'Sold #'=>totalOf("SELECT SUM(e.qty)/1000 FROM entries e JOIN history h ON h.doc=e.doc WHERE invoice IS NOT NULL AND h.day BETWEEN ? AND ?",...$period),'Rejected #'=>totalOf("SELECT SUM(waste)/1000 FROM docs WHERE kind='Production' AND day BETWEEN ? AND ?",...$period),'Finished stock #'=>totalOf("SELECT SUM(m.qty)/1000 FROM moves m JOIN items i ON i.id=m.item WHERE i.kind='Product' AND m.day<=?",$b)];
}
function formatMetric($key,$n){return str_ends_with($key,'#')?number_format($n):money($n);}
