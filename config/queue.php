<?php
return [
'default'=>env('QUEUE_CONNECTION','redis'),
'connections'=>[
'sync'=>['driver'=>'sync'],
'redis'=>['driver'=>'redis','connection'=>env('REDIS_QUEUE_CONNECTION','default'),'queue'=>env('REDIS_QUEUE','default'),'retry_after'=>(int)env('REDIS_QUEUE_RETRY_AFTER',90),'block_for'=>null,'after_commit'=>false],
'redis_pi_market'=>['driver'=>'redis','connection'=>env('REDIS_QUEUE_CONNECTION','default'),'queue'=>'pi_market','retry_after'=>(int)env('REDIS_PI_MARKET_QUEUE_RETRY_AFTER',960),'block_for'=>null,'after_commit'=>false],
],
'batching'=>['database'=>env('DB_CONNECTION','mysql'),'table'=>'job_batches'],
'failed'=>['driver'=>'database-uuids','database'=>env('DB_CONNECTION','mysql'),'table'=>'failed_jobs'],
];
