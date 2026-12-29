<?php

namespace App\Support;

use App\Models\{Child, DriverVehicleHistory, Emergency, LeaveRequest, MobileNotification, Rating, SubscriptionPayment, SupportRequest};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PanelModuleAccess
{
    private const TABLES = [
        'VehicleController' => 'vehicles', 'SchoolController' => 'schools',
        'VehicleTypeController' => 'vehicle_types', 'EmergencyTypeController' => 'emergency_types',
        'BookingController' => 'bookings', 'RouteController' => 'routes', 'StopPickupController' => 'stops_pickup',
        'AboutSectionController' => 'about_sections', 'ServiceController' => 'service',
        'BenefitSectionController' => 'benefit_section', 'ClientSectionController' => 'client_section',
        'HowItWorkController' => 'how_it_works', 'TestimonialSectionController' => 'testimonial_sections',
        'FaqSectionController' => 'faq_sections', 'PricingPlanSectionController' => 'pricing_plans',
        'MsbAppSectionController' => 'msb_app_section', 'SocialMediaController' => 'social_media',
        'ContactMessageController' => 'contact_messages',
    ];

    public function deniedResource(Request $request): ?string
    {
        $actor = $request->user();
        if ($actor->isAdmin()) return null;
        $route = $request->route();
        $name = class_basename($route->getControllerClass() ?? '');
        $action = $route->getActionMethod();
        if (in_array($name, ['RoleController', 'PermissionController'], true)) return 'administration';
        if ($name === 'ActivityLogController' || $action === 'getPincode') return null;
        if ($name === 'SchoolController' && in_array($action, ['downloadExport','exportDeletedSchool','forceDelete','loginAs'], true)) return 'school';
        if ($name === 'BookingController' && $request->filled('child_id')) {
            $child = $request->input('child_id');
            if (!$this->valid($child) || !$actor->restrictChildren(Child::query())->whereKey($child)->exists()) return 'child';
        }
        $params = $route->parameters();
        unset($params['schoolSlug']);
        $ids = str_starts_with($action, 'multiDelete') ? (array) $request->input('ids', []) : array_values($params);
        if (!$ids) return null;
        foreach ($ids as &$value) {
            if ($value instanceof Model) $value = $value->getKey();
            if (!$this->valid($value)) return 'record';
        }
        unset($value);
        $ids = array_unique(array_map('intval', $ids));
        $controller = $route->getController();
        $table = self::TABLES[$name] ?? null;
        if ($action === 'vehicleDrivers') $table = 'vehicles';
        if ($action === 'routePoints') $table = 'routes';
        if (in_array($action, ['driverVehicles','getLiveTracking'], true)) {
            $query = $actor->accessibleDrivers();
        } elseif ($table) {
            $query = DB::table($table);
            if ($table === 'schools') {
                $query->where('user_id', $actor->id);
            } elseif (str_contains($route->getControllerClass(), '\\Frontend\\')) {
                // Unowned site content is shared under the existing CMS permissions.
                $query->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $actor->id));
            } elseif ($actor->isSchool()) {
                $query->where(function ($q) use ($actor, $table) {
                    $q->whereIn('school_id', $actor->panelSchools())
                        ->orWhere(fn ($legacy) => $legacy->whereNull('school_id')->where('user_id', $actor->id));
                    if ($table === 'stops_pickup') {
                        $q->orWhere(fn ($legacy) => $legacy->whereNull('school_id')->whereIn('route_id',
                            DB::table('routes')->select('id')->whereIn('school_id', $actor->panelSchools())));
                    }
                });
            } else {
                $query->where('user_id', $actor->id);
            }
        } elseif ($name === 'PackageDetailController') {
            $query = $controller->packageAccessQuery($request);
        } elseif ($name === 'PaymentHistoryController') {
            $controller->applyPaymentScope($query = SubscriptionPayment::query(), $request);
        } elseif ($name === 'RatingController') {
            $controller->applyRatingVisibilityScope($query = Rating::query(), $request);
        } elseif ($name === 'EmergencyController') {
            $controller->applyEmergencyVisibilityScope($query = Emergency::query(), $request);
        } elseif ($name === 'DriverVehicleHistoryController') {
            $controller->applyDriverHistoryOwnershipScope($query = DriverVehicleHistory::query(), $request);
        } elseif (in_array($name, ['MobileRequestController','PushNotificationController'], true)) {
            $panel = $controller->resolvePanelContext($request);
            if ($name === 'PushNotificationController') {
                $controller->applyNotificationPanelScope($query = MobileNotification::query(), $panel);
            } elseif (str_ends_with($action, 'Leave')) {
                $controller->applyLeavePanelScope($query = LeaveRequest::query(), $panel, $request);
            } else {
                $query = SupportRequest::query();
                if ($panel['school_id']) $controller->applySupportSchoolScope($query, $panel['school_id']);
            }
            if (!$panel['school_id']) $query->where('user_id', $actor->id);
        } else {
            return 'record';
        }
        return $query->whereIn('id', $ids)->count() === count($ids) ? null : 'record';
    }

    private function valid($id): bool
    {
        return (is_int($id) || is_string($id)) && ctype_digit((string) $id) && (int) $id > 0;
    }
}
