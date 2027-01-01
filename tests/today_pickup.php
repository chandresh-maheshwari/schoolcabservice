<?php
use App\Http\Controllers\MobileRequestController;
use Illuminate\Http\Request;
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
$db=DB::connection();
if ($db->getDatabaseName()!==':memory:') throw new Exception('Not isolated');
foreach (['parents'=>'id,login_user_id,deleted','children'=>'id INTEGER PRIMARY KEY,parent_id,deleted,route_id,pickup_name,stop_name,today_pickup_name,today_pickup_date,updated_at','routes'=>'id INTEGER PRIMARY KEY,route_json,deleted','stops_pickup'=>'id INTEGER PRIMARY KEY,route_id INTEGER,pickup_name,stop_name,sequence_order,latitude,longitude,deleted'] as $table=>$cols) $db->statement("create table $table ($cols)");
$db->insert("insert into parents values(4,5,0)");
$db->insert("insert into children values(1,4,0,2,'10','10',null,null,null)");
$db->table('routes')->insert(['id'=>2,'deleted'=>0,'route_json'=>json_encode(['pickup_points'=>[['name'=>'Regular','lat'=>1,'lng'=>1],['name'=>'Temporary','lat'=>2,'lng'=>2]]])]);
$db->insert("insert into stops_pickup values(10,2,'Regular','School',1,1,1,0),(11,2,'Temporary','School',2,2,2,0)");
$user=new class extends App\Models\User {
    public function restrictChildren($query, bool $write=false) { return $query->where('parent_id',4); }
};
$user->id=5;
$user->email='test@example.org';
Auth::setUser($user);
foreach (['PATCH','DELETE'] as $method) {
    $r=Request::create('/api/mobile/children/1/today-pickup-stop',$method,['pickupName'=>'11']);
    $app->instance('request',$r);
    $reply=app(MobileRequestController::class)->saveTodayPickupStop($r,1)->getData(true);
    $row=$db->table('children')->first();
    $today = $method === 'PATCH' ? '11' : null;
    $date = $today ? now('Asia/Kolkata')->toDateString() : null;
    if ($row->pickup_name !== '10' || $row->today_pickup_name !== $today
        || $row->today_pickup_date !== $date
        || ($reply['data']['pickupName'] ?? null) !== '10'
        || $reply['data']['todayPickupName'] !== ($today ?? '')) {
        throw new RuntimeException("$method did not keep both pickup points separate");
    }
    echo "$method passed\n";
}
