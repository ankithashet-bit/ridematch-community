<?php
/**
 * RideMatch - Passenger Booking Interface
 * /passenger/book.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/csrf.php';

$passenger = require_passenger();
$csrf_token = get_csrf_token();
$base_url = get_base_url();

// Fetch summary metrics for dashboard strip
$pdo = get_db_connection();
$metricsStmt = $pdo->prepare("
    SELECT 
        COUNT(CASE WHEN status = 'completed' THEN 1 END) AS total_completed_rides,
        COALESCE(SUM(CASE WHEN status = 'completed' THEN fare ELSE 0 END), 0) AS total_spent,
        COALESCE(AVG(CASE WHEN status = 'completed' THEN pickup_eta_min ELSE NULL END), 4.2) AS avg_pickup_wait_min
    FROM rides
    WHERE passenger_id = :passenger_id
");
$metricsStmt->execute([':passenger_id' => $passenger['id']]);
$metrics = $metricsStmt->fetch();

$totalRides = (int) $metrics['total_completed_rides'];
$totalSpent = round((float) $metrics['total_spent'], 2);
$avgWaitMin = round((float) $metrics['avg_pickup_wait_min'], 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book a Ride - RideMatch Mysuru</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🚖</text></svg>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
</head>
<body>

    <!-- Simulation Header Bar -->
    <div class="sim-banner">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <span class="sim-badge" title="Live prototype with real-time GPS, multi-tier vehicles, and spatial surge calculations">
                <span class="sim-dot"></span> Simulated / Live Hybrid
            </span>
            <span>Mysuru Prototype &bull; Central Zone Grid Active</span>
        </div>
        <div>
            <span style="opacity: 0.85;"><i class="fa-solid fa-satellite-dish"></i> Polling 3s Telemetry</span>
        </div>
    </div>

    <!-- Navigation Bar -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="<?php echo $base_url; ?>/passenger/book.php" class="brand">
                <i class="fa-solid fa-car-side" style="color: var(--primary);"></i>
                RideMatch
                <span class="brand-badge">Passenger</span>
            </a>
            
            <ul class="nav-links">
                <li><a href="<?php echo $base_url; ?>/passenger/book.php" class="nav-link active"><i class="fa-solid fa-map-location-dot"></i> Book Ride</a></li>
                <li><a href="<?php echo $base_url; ?>/passenger/history.php" class="nav-link"><i class="fa-solid fa-clock-rotate-left"></i> Ride History</a></li>
                <li><a href="<?php echo $base_url; ?>/passenger/impact.php" class="nav-link"><i class="fa-solid fa-chart-line"></i> Impact</a></li>
                <li><a href="<?php echo $base_url; ?>/admin/index.php" class="nav-link"><i class="fa-solid fa-brain"></i> AI Zones</a></li>
            </ul>

            <!-- Voice Controls & User Menu -->
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <!-- Voice Controls -->
                <div class="voice-nav-controls">
                    <select id="voice-lang-select" class="lang-selector" title="Voice Announcement Language">
                        <option value="en">English (EN)</option>
                        <option value="kn">ಕನ್ನಡ (KN)</option>
                        <option value="hi">हिन्दी (HI)</option>
                    </select>
                    <button type="button" id="btn-toggle-voice" class="btn-voice-mute" title="Toggle Voice Announcements">
                        <i class="fa-solid fa-volume-high" id="voice-icon"></i>
                    </button>
                </div>

                <div class="user-menu">
                    <div class="user-avatar" title="<?php echo htmlspecialchars($passenger['email']); ?>">
                        <?php echo strtoupper(substr($passenger['name'], 0, 1)); ?>
                    </div>
                    <div style="display: flex; flex-direction: column; font-size: 0.85rem;">
                        <span style="font-weight: 700; color: var(--slate-900);"><?php echo htmlspecialchars($passenger['name']); ?></span>
                        <span style="font-size: 0.75rem; color: var(--slate-500);">Passenger</span>
                    </div>
                    <a href="<?php echo $base_url; ?>/passenger/logout.php" class="btn-logout" title="Log out">
                        <i class="fa-solid fa-arrow-right-from-bracket"></i>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container">

        <!-- Passenger Dashboard Strip -->
        <div class="metrics-strip">
            <div class="metric-card">
                <div class="metric-icon">
                    <i class="fa-solid fa-route"></i>
                </div>
                <div class="metric-info">
                    <span class="metric-label">Completed Rides</span>
                    <span class="metric-value"><?php echo $totalRides; ?></span>
                </div>
            </div>

            <div class="metric-card">
                <div class="metric-icon" style="background: var(--success-light); color: var(--success);">
                    <i class="fa-solid fa-indian-rupee-sign"></i>
                </div>
                <div class="metric-info">
                    <span class="metric-label">Total Spent</span>
                    <span class="metric-value">₹<?php echo number_format($totalSpent, 2); ?></span>
                </div>
            </div>

            <div class="metric-card">
                <div class="metric-icon" style="background: var(--warning-light); color: var(--warning);">
                    <i class="fa-solid fa-stopwatch"></i>
                </div>
                <div class="metric-info">
                    <span class="metric-label">Avg Pickup Wait</span>
                    <span class="metric-value"><?php echo $avgWaitMin; ?> <span style="font-size: 0.85rem; font-weight: 500; color: var(--slate-500);">min</span></span>
                </div>
            </div>

            <div class="metric-card">
                <div class="metric-icon" style="background: #ede9fe; color: #7c3aed;">
                    <i class="fa-solid fa-taxi"></i>
                </div>
                <div class="metric-info">
                    <span class="metric-label">Active Nearby Drivers</span>
                    <span class="metric-value" id="active-driver-count">--</span>
                </div>
            </div>
        </div>

        <!-- Booking Main Grid: Form Left, Map Right -->
        <div class="booking-grid">
            
            <!-- Left Column: Booking Form, Vehicle Selector & Fare Card -->
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Where are you heading?</h2>
                        <p style="font-size: 0.825rem; color: var(--slate-500);">Select locations on the map or type Mysuru addresses</p>
                    </div>
                    <button type="button" id="btn-open-sos" class="btn-sos" title="Urgent medical transport to hospital">
                        <i class="fa-solid fa-truck-medical"></i> SOS Emergency
                    </button>
                </div>

                <!-- Geofence 30km Alert Banner -->
                <div id="geofence-banner" class="geofence-alert-box" style="display: none;">
                    <div>
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <span>No drivers in your area, the demo covers Mysuru.</span>
                    </div>
                    <button type="button" id="btn-use-demo-city" class="btn btn-secondary" style="width: auto; padding: 0.35rem 0.75rem; font-size: 0.775rem;">
                        <i class="fa-solid fa-location-crosshairs"></i> Use demo city
                    </button>
                </div>

                <!-- GPS Accuracy Warning -->
                <div id="accuracy-warning" class="accuracy-warning-box" style="display: none;">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span>Location accuracy is low (~<strong id="accuracy-meters">--</strong>m). You can drag the green pin on the map to refine your exact pickup point.</span>
                </div>

                <form id="booking-form">
                    <input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" id="pickup_lat" name="pickup_lat">
                    <input type="hidden" id="pickup_lng" name="pickup_lng">
                    <input type="hidden" id="drop_lat" name="drop_lat">
                    <input type="hidden" id="drop_lng" name="drop_lng">
                    <input type="hidden" id="selected_vehicle_type" name="vehicle_type" value="cab">

                    <!-- Pickup Input -->
                    <div class="form-group">
                        <label class="form-label" for="pickup_text">
                            <span><i class="fa-solid fa-circle-dot" style="color: var(--success);"></i> Pickup Location</span>
                            <button type="button" id="btn-locate-me" class="btn-map-action" style="padding: 0.2rem 0.5rem; font-size: 0.725rem;">
                                <i class="fa-solid fa-location-crosshairs"></i> Use my location
                            </button>
                        </label>
                        <div class="input-with-icon">
                            <i class="fa-solid fa-location-dot input-prefix-icon" style="color: var(--success);"></i>
                            <input type="text" id="pickup_text" name="pickup_text" class="form-control" placeholder="Search pickup (e.g. Mysore Palace, Gokulam)" autocomplete="off" required>
                            <button type="button" class="input-clear-btn" id="clear-pickup" style="display: none;" title="Clear pickup"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                        <div class="suggestions-dropdown" id="pickup-suggestions"></div>
                    </div>

                    <!-- Swap Pickup and Destination Button -->
                    <div class="swap-locations-wrapper">
                        <div class="swap-line"></div>
                        <button type="button" id="btn-swap-locations" class="btn-swap-locations" title="Swap pickup and destination">
                            <i class="fa-solid fa-arrows-up-down"></i>
                            <span>Swap</span>
                        </button>
                        <div class="swap-line"></div>
                    </div>

                    <!-- Destination Input -->
                    <div class="form-group">
                        <label class="form-label" for="drop_text">
                            <span><i class="fa-solid fa-location-pin" style="color: var(--danger);"></i> Destination</span>
                        </label>
                        <div class="input-with-icon">
                            <i class="fa-solid fa-flag-checkered input-prefix-icon" style="color: var(--danger);"></i>
                            <input type="text" id="drop_text" name="drop_text" class="form-control" placeholder="Search destination (e.g. Railway Station, Mall of Mysore)" autocomplete="off" required>
                            <button type="button" class="input-clear-btn" id="clear-drop" style="display: none;" title="Clear destination"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                        <div class="suggestions-dropdown" id="drop-suggestions"></div>
                    </div>

                    <!-- Map Selection Helper Mode Pill -->
                    <div style="display: flex; gap: 0.5rem; margin-bottom: 1.25rem;">
                        <button type="button" id="btn-mode-pickup" class="btn-map-action active" style="flex: 1; justify-content: center;">
                            <i class="fa-solid fa-hand-pointer"></i> Set Pickup via Map
                        </button>
                        <button type="button" id="btn-mode-drop" class="btn-map-action" style="flex: 1; justify-content: center;">
                            <i class="fa-solid fa-hand-pointer"></i> Set Drop via Map
                        </button>
                    </div>

                    <!-- Feature: Women-Only Ride (Verified Women Drivers Only) - Gated per Trip, not on Auth -->
                    <div class="pool-toggle-card" id="women-only-toggle-container" style="background: #fdf2f8; border: 1.5px solid #fbcfe8; margin-top: 0.5rem; margin-bottom: 0.75rem;">
                        <div class="pool-info">
                            <span class="pool-title" style="color: #9d174d;">
                                <i class="fa-solid fa-venus" style="color: #db2777;"></i> Women-only ride (verified women drivers only)
                                <span class="pool-discount-tag" style="background: #fce7f3; color: #be185d;">Verified Women Only</span>
                            </span>
                            <span class="pool-subtitle" style="color: #831843;">For women passengers — matches verified women drivers only at no extra fare</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" id="women_only" name="women_only">
                            <span class="slider" style="background-color: #f472b6;"></span>
                        </label>
                    </div>

                    <!-- Feature A: Vehicle Selector List (Uber / Ola Style) -->
                    <div class="vehicle-selector-wrap" id="vehicle-selector-wrap" style="display: none;">
                        <div class="vehicle-selector-title">
                            <span>Choose Vehicle</span>
                            <span id="zone-surge-tag" class="surge-badge"><i class="fa-solid fa-bolt"></i> 1.0x Surge</span>
                        </div>
                        <div class="vehicle-options-list" id="vehicle-options-list">
                            <!-- Populated dynamically: Bike, Auto, Cab, SUV -->
                        </div>

                        <!-- AI Dynamic Surge Pricing Transparency Card -->
                        <div id="ai-surge-transparency-card" style="display: none; background: #fffbeb; border: 1.5px solid #fde68a; border-radius: 10px; padding: 0.85rem; margin-top: 0.85rem;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.4rem;">
                                <span style="font-size: 0.75rem; font-weight: 800; color: #92400e; text-transform: uppercase; letter-spacing: 0.04em; display: flex; align-items: center; gap: 0.35rem;">
                                    <i class="fa-solid fa-bolt" style="color: #f59e0b;"></i> AI Dynamic Surge Transparency
                                </span>
                                <span id="ai-surge-badge-pill" style="background: #f59e0b; color: #fff; font-size: 0.725rem; font-weight: 800; padding: 0.15rem 0.5rem; border-radius: 9999px;">
                                    1.5x Multiplier
                                </span>
                            </div>
                            
                            <div style="font-size: 0.775rem; color: #78350f; line-height: 1.45; margin-bottom: 0.6rem;" id="ai-surge-reason-text">
                                High demand predicted in this zone for the next 30 minutes.
                            </div>

                            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.5rem; background: #ffffff; padding: 0.55rem; border-radius: 6px; border: 1px solid #fef3c7; text-align: center; font-size: 0.75rem;">
                                <div>
                                    <div style="color: #64748b; font-size: 0.675rem; font-weight: 600;">STANDARD FARE</div>
                                    <div style="font-weight: 800; color: #0f172a;" id="ai-fare-subtotal">₹--</div>
                                </div>
                                <div>
                                    <div style="color: #64748b; font-size: 0.675rem; font-weight: 600;">SURGE EXTRA</div>
                                    <div style="font-weight: 800; color: #b45309;" id="ai-fare-extra">+₹0.00</div>
                                </div>
                                <div>
                                    <div style="color: #64748b; font-size: 0.675rem; font-weight: 600;">SAFETY CAP</div>
                                    <div style="font-weight: 800; color: #059669;">Max 2.0x</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Share Ride (Pool) Toggle -->
                    <div class="pool-toggle-card" id="pool-toggle-container">
                        <div class="pool-info">
                            <span class="pool-title">
                                <i class="fa-solid fa-users" style="color: var(--primary);"></i> Share Ride (Pool)
                                <span class="pool-discount-tag">Save 25%</span>
                            </span>
                            <span class="pool-subtitle">Matched with a compatible rider if available</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" id="is_pooled" name="is_pooled">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Feature: Safety Mode (Active Protection) -->
                    <div class="pool-toggle-card" id="safety-mode-container" style="background: #f0fdf4; border: 1.5px solid #bbf7d0; margin-top: -0.35rem;">
                        <div class="pool-info">
                            <span class="pool-title" style="color: #166534;">
                                <i class="fa-solid fa-shield-halved" style="color: #16a34a;"></i> Safety Mode
                                <span class="pool-discount-tag" style="background: #dcfce7; color: #15803d;">Active Shield</span>
                            </span>
                            <span class="pool-subtitle" style="color: #14532d;">Ride PIN, live trip sharing, safety check-ins &amp; route deviation alerts</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" id="safety_mode" name="safety_mode">
                            <span class="slider" style="background-color: #22c55e;"></span>
                        </label>
                    </div>

                    <!-- Selected Fare Summary Box -->
                    <div class="fare-estimate-box" id="fare-box" style="display: none;">
                        <div class="fare-row">
                            <span><i class="fa-solid fa-arrows-left-right" style="width: 18px;"></i> Trip Distance:</span>
                            <strong id="fare-distance">-- km</strong>
                        </div>
                        <div class="fare-row">
                            <span><i class="fa-solid fa-hourglass-half" style="width: 18px;"></i> Estimated Trip Time:</span>
                            <strong id="fare-trip-eta">-- min</strong>
                        </div>
                        <div class="fare-row">
                            <span><i class="fa-solid fa-taxi" style="width: 18px;"></i> Selected Vehicle Pickup ETA:</span>
                            <strong id="fare-pickup-eta" style="color: var(--primary);">-- min</strong>
                        </div>
                        <div class="fare-row" id="pool-discount-row" style="display: none; color: var(--success);">
                            <span><i class="fa-solid fa-tags" style="width: 18px;"></i> Pool Sharing Discount (25%):</span>
                            <strong id="fare-pool-discount">-₹0.00</strong>
                        </div>
                        <div class="fare-row total">
                            <span>Approximate Fare:</span>
                            <span style="color: var(--primary-dark); font-size: 1.25rem;" id="fare-final-amount">₹--</span>
                        </div>
                    </div>

                    <!-- Request Ride Button -->
                    <button type="submit" id="btn-request-ride" class="btn btn-primary" disabled>
                        <i class="fa-solid fa-bolt"></i> Request Ride
                    </button>
                </form>
            </div>

            <!-- Right Column: Interactive Map -->
            <div class="map-container">
                <div id="book-map"></div>

                <!-- Floating Route Information Card on Map (Distance, ETA & Route Type) -->
                <div id="map-route-card" class="map-route-card" style="display: none;">
                    <div class="route-card-main">
                        <div class="route-card-stat">
                            <i class="fa-solid fa-route" style="color: var(--primary);"></i>
                            <span id="route-card-distance">-- km</span>
                        </div>
                        <div class="route-card-divider"></div>
                        <div class="route-card-stat">
                            <i class="fa-solid fa-stopwatch" style="color: #f59e0b;"></i>
                            <span id="route-card-eta">-- min</span>
                        </div>
                    </div>
                    <div class="route-card-footer">
                        <span id="route-card-badge" class="route-type-badge badge-osrm">
                            <i class="fa-solid fa-road"></i> Fastest Road Route
                        </span>
                    </div>
                </div>

                <!-- Map Overlay Quick Shortcuts -->
                <div class="map-quick-actions">
                    <span style="font-size: 0.7rem; font-weight: 700; color: var(--slate-500); text-transform: uppercase; padding: 0 0.2rem;">Quick Locations</span>
                    <button type="button" class="btn-map-action" onclick="setQuickLocation('palace')">
                        <i class="fa-solid fa-landmark"></i> Mysore Palace
                    </button>
                    <button type="button" class="btn-map-action" onclick="setQuickLocation('station')">
                        <i class="fa-solid fa-train"></i> Railway Station
                    </button>
                    <button type="button" class="btn-map-action" onclick="setQuickLocation('infosys')">
                        <i class="fa-solid fa-building"></i> Infosys Hebbal
                    </button>
                    <button type="button" class="btn-map-action" onclick="setQuickLocation('chamundi')">
                        <i class="fa-solid fa-mountain"></i> Chamundi Hill
                    </button>
                </div>
            </div>

        </div>
    </div>

    <!-- SOS Emergency Modal -->
    <div id="sos-modal" class="modal-overlay" style="display: none;">
        <div class="modal-dialog">
            <div class="sos-header">
                <div class="sos-title">
                    <i class="fa-solid fa-truck-medical"></i> Medical Emergency Dispatch
                </div>
                <button type="button" id="btn-close-sos" style="background:none; border:none; font-size:1.25rem; color:#991b1b; cursor:pointer;">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="sos-body">
                <div style="margin-bottom: 1rem;">
                    <p style="font-weight: 700; color: #991b1b; font-size: 1.05rem; margin-bottom: 0.35rem;">
                        Is this a medical emergency?
                    </p>
                    <p style="font-size: 0.85rem; color: var(--slate-600); line-height: 1.45;">
                        This immediately dispatches the closest available Cab or SUV strictly by distance without fairness queuing. Surge pricing is waived.
                    </p>
                </div>

                <!-- Safety / Prototype Notice -->
                <div class="sos-notice-box">
                    <i class="fa-solid fa-circle-exclamation" style="font-size: 1.1rem; flex-shrink: 0;"></i>
                    <span><strong>Prototype Notice:</strong> This software does not contact real emergency services (Police / Ambulance). For critical life-threatening conditions, please dial 108 directly.</span>
                </div>

                <!-- 108 Call Link -->
                <div style="margin-bottom: 1.25rem; display: flex; gap: 0.75rem;">
                    <a href="tel:108" class="btn btn-danger" style="flex: 1; text-decoration: none; background: #dc2626; border-color: #dc2626;">
                        <i class="fa-solid fa-phone"></i> Call 108 (Govt Ambulance)
                    </a>
                </div>

                <!-- Select Destination Hospital -->
                <label style="font-size: 0.825rem; font-weight: 700; color: var(--slate-700); margin-bottom: 0.5rem; display: block;">
                    <i class="fa-solid fa-hospital" style="color: var(--danger);"></i> Select Destination Hospital in Mysuru:
                </label>
                <div class="hospitals-list" id="sos-hospitals-list">
                    <div style="text-align: center; padding: 1rem; color: var(--slate-400); font-size: 0.85rem;">
                        <i class="fa-solid fa-spinner fa-spin"></i> Loading Mysuru hospitals...
                    </div>
                </div>

                <!-- Dispatch SOS Button -->
                <button type="button" id="btn-confirm-sos" class="btn btn-danger" style="width: 100%; font-size: 1rem; padding: 0.85rem; background: #dc2626; border-color: #dc2626;">
                    <i class="fa-solid fa-bolt"></i> Dispatch Nearest Emergency Cab / SUV
                </button>
            </div>
        </div>
    </div>

    <!-- Floating Demo Guide Button -->
    <button type="button" id="btn-toggle-demo-guide" class="btn-floating-demo" title="Interactive 6-step walkthrough & demo tools">
        <i class="fa-solid fa-compass"></i> Demo Guide <span id="demo-guide-badge" class="badge-cab" style="font-size: 0.7rem; padding: 0.1rem 0.4rem; border-radius: 10px;">6 Steps</span>
    </button>

    <!-- Demo Guide Drawer / Modal -->
    <div id="demo-guide-modal" class="modal-overlay" style="display: none;">
        <div class="modal-dialog" style="max-width: 480px;">
            <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid var(--slate-200); padding: 1rem 1.25rem;">
                <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                    <h3 style="font-size: 1.1rem; font-weight: 800; color: var(--slate-900); display: flex; align-items: center; gap: 0.5rem;">
                        <i class="fa-solid fa-list-check" style="color: var(--primary);"></i> RideMatch Demo Guide
                    </h3>
                    <button type="button" id="btn-close-demo-guide" style="background:none; border:none; font-size:1.1rem; color:var(--slate-400); cursor:pointer;">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>
            <div style="padding: 1.25rem;">
                <p style="font-size: 0.825rem; color: var(--slate-600); margin-bottom: 1rem;">
                    Follow this 4-minute scripted walkthrough to test every feature of the RideMatch prototype:
                </p>

                <!-- 6-step checklist -->
                <div class="demo-checklist-list">
                    <label class="checklist-item" id="chk-item-1">
                        <input type="checkbox" id="step-chk-1" data-step="1">
                        <div><strong>1. Book a Cab:</strong> Select pickup and destination (e.g. Palace to Station).</div>
                    </label>
                    <label class="checklist-item" id="chk-item-2">
                        <input type="checkbox" id="step-chk-2" data-step="2">
                        <div><strong>2. Observe Surge Pricing:</strong> Check zone surge tag (1.0x - 2.5x).</div>
                    </label>
                    <label class="checklist-item" id="chk-item-3">
                        <input type="checkbox" id="step-chk-3" data-step="3">
                        <div><strong>3. Inspect "Why this driver?":</strong> View MCDA breakdown and comparison.</div>
                    </label>
                    <label class="checklist-item" id="chk-item-4">
                        <input type="checkbox" id="step-chk-4" data-step="4">
                        <div><strong>4. Simulate Rejection:</strong> Click "Reject" on live tracking to watch reassignment.</div>
                    </label>
                    <label class="checklist-item" id="chk-item-5">
                        <input type="checkbox" id="step-chk-5" data-step="5">
                        <div><strong>5. Voice Announcements:</strong> Switch language to Kannada (ಕನ್ನಡ) or Hindi.</div>
                    </label>
                    <label class="checklist-item" id="chk-item-6">
                        <input type="checkbox" id="step-chk-6" data-step="6">
                        <div><strong>6. Test SOS Emergency:</strong> Click SOS button for medical transport.</div>
                    </label>
                </div>

                <!-- Simulator Speed Selector -->
                <div style="background: var(--slate-50); border: 1px solid var(--slate-200); border-radius: var(--radius-md); padding: 0.75rem 0.9rem; margin-bottom: 1.25rem; display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <span style="font-size: 0.8rem; font-weight: 700; color: var(--slate-700); display: block;">Simulation Speed</span>
                        <span style="font-size: 0.725rem; color: var(--slate-500);">Telemetry &amp; Driver polling rate</span>
                    </div>
                    <select id="demo-speed-select" class="form-control" style="width: auto; padding: 0.3rem 0.6rem; font-size: 0.8rem;">
                        <option value="1">1x (Normal 3s)</option>
                        <option value="2">2x (Fast 1.5s)</option>
                        <option value="4">4x (Ultra 0.75s)</option>
                    </select>
                </div>

                <!-- Reset Demo Data Button -->
                <button type="button" id="btn-reset-demo-data" class="btn btn-secondary" style="font-size: 0.825rem; border-color: var(--slate-300); width: 100%;">
                    <i class="fa-solid fa-rotate-left"></i> Reset Demo Data (Restore 15 Drivers)
                </button>
            </div>
        </div>
    </div>

    <!-- Toast Notifications Container -->
    <div class="toast-container" id="toast-container"></div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <!-- Voice Translations & Engine -->
    <script src="<?php echo $base_url; ?>/assets/js/voice_messages.js"></script>
    <script>
        const BASE_URL = <?php echo json_encode($base_url); ?>;
        const PASSENGER_NAME = <?php echo json_encode($passenger['name']); ?>;
        const USE_REAL_GPS = <?php echo USE_REAL_GPS ? 'true' : 'false'; ?>;
    </script>
    <!-- Shared RideActions Module -->
    <script src="<?php echo $base_url; ?>/assets/js/ride_actions.js"></script>
    <script src="<?php echo $base_url; ?>/assets/js/book.js"></script>
    <!-- Global Floating SOS Sheet -->
    <script src="<?php echo $base_url; ?>/assets/js/sos_sheet.js"></script>
    <!-- Ride Assistant Voice & Text Chatbot -->
    <script src="<?php echo $base_url; ?>/assets/js/chatbot.js"></script>
</body>
</html>
