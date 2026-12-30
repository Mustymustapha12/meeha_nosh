<?php
require __DIR__.'/../app/access.php';
$admin=['epoch'=>1];
$person=['id'=>5,'secret'=>'fixture','revision'=>1];
$session=['hash'=>fingerprint($person),'until'=>1800];
if(!validSession($person,$session,1799)||validSession($person,$session,1800)||validSession([],$session,1)||validSession($person,[],1))throw new Exception('Check idle expiry');
$admin['epoch']++;
if(validSession($person,$session,1))throw new Exception('Check restore revocation');
echo "Session expiry and revocation passed\n";
