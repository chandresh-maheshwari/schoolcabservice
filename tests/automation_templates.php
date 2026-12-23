<?php

use App\Services\PushNotificationService;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
    'database.connections.sqlite.url' => null, 'logging.default' => 'null']);
(require __DIR__.'/../database/migrations/2026_03_26_120000_create_push_notification_settings_table.php')->up();
$service = new PushNotificationService();
$settings = $service->settings();
foreach (['child_picked_up', 'pickup_cancelled', 'child_dropped_home', 'morning_trip_completed',
    'afternoon_trip_completed', 'driver_emergency_alert', 'vehicle_near_school'] as $key) {
    if (!isset($settings[$key])) throw new RuntimeException("Missing $key");
    $settings[$key]['title_template'] = 'Saved {{tripType}}';
    $settings[$key]['message_template'] = "  $key {{ childName }} at {{stopLabel}}.\nThank you!  ";
}
$service->saveSettings($settings);
$service->saveSettings($settings);
if (DB::table(PushNotificationService::SETTINGS_TABLE)->count() !== count($settings)) {
    throw new RuntimeException('Settings were duplicated');
}
$result = $service->sendEventToUsers('child_picked_up', [], [
    'tripType' => 'morning', 'childName' => 'Ritik', 'stopLabel' => 'Jamalpur',
]);
if ($result['title'] !== 'Saved morning' || $result['message'] !== "  child_picked_up Ritik at Jamalpur.\nThank you!  ") {
    throw new RuntimeException('Saved copy was not used');
}
$service->saveSettings(['vehicle_near_school' => ['enabled' => false] + $settings['vehicle_near_school']]);
if (empty($service->sendEventToUsers('vehicle_near_school', [])['skipped'])) {
    throw new RuntimeException('Disabled event was sent');
}
$service->saveSettings([
    'driver_emergency_alert' => [
        'enabled' => true, 'title_template' => 'SOS {{driverName}}',
        'message_template' => '{{emergencyType}} at {{routeLabel}}{{detailSuffix}}',
    ],
    'subscription_created' => [
        'enabled' => true, 'title_template' => 'Welcome',
        'message_template' => '{{childName}} uses {{serviceType}}',
    ],
]);
$sos = $service->sendEventToUsers('driver_emergency_alert', [], [
    'driverName' => 'Sam', 'emergencyType' => 'Flat tyre', 'routeLabel' => 'South', 'detailSuffix' => ': delayed',
]);
if ($sos['title'] !== 'SOS Sam' || $sos['message'] !== 'Flat tyre at South: delayed') {
    throw new RuntimeException('SOS message mismatch');
}
$child = new App\Models\Child();
$child->child_name = 'Ritik';
$child->setRelation('school', null)->setRelation('parent', null);
$subscription = new App\Models\ChildSubscription();
$subscription->service_type = 'vehicle';
$subscription->setRelation('child', $child);
if ($service->subscriptionCreatedCopy($subscription)['message'] !== 'Ritik uses Vehicle') {
    throw new RuntimeException('Subscription message mismatch');
}
$off = [];
foreach ($service->settings() as $key => $row) {
    $off[$key] = ['enabled' => false] + $row;
}
$service->saveSettings($off);
foreach ($service->settings() as $key => $row) {
    if ($row['enabled'] || empty($service->sendEventToUsers($key, [])['skipped'])) {
        throw new RuntimeException('Disabled event was sent: '.$key);
    }
}
echo "Template save, rendering, SOS, subscription and disabled events passed.\n";
