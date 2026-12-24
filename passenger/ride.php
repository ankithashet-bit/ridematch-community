<?php
/**
 * RideMatch - Live Ride Tracking Interface
 * /passenger/ride.php?id=
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/csrf.php';

$passenger = require_passenger();
$rideId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($rideId <= 0) {
    header("Location: " . get_base_url() . "/passenger/book.php");
    exit;
}

$base_url = get_base_url();
$csrf_token = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Ride Tracking #<?php echo $rideId; ?> - RideMatch</title>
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
            <span class="sim-badge"><span class="sim-dot"></span> Simulated / Live Ride</span>
            <span>RideMatch Live Dispatch &bull; Telemetry Polling (3s)</span>
        </div>
        <div>
            <span>Ride #<?php echo $rideId; ?> &bull; Mysuru</span>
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
                <li><a href="<?php echo $base_url; ?>/passenger/book.php" class="nav-link"><i class="fa-solid fa-map-location-dot"></i> Book Ride</a></li>
                <li><a href="<?php echo $base_url; ?>/passenger/history.php" class="nav-link"><i class="fa-solid fa-clock-rotate-left"></i> Ride History</a></li>
                <li><a href="<?php echo $base_url; ?>/passenger/impact.php" class="nav-link"><i class="fa-solid fa-chart-line"></i> Impact</a></li>
            </ul>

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
                    <div class="user-avatar">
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

        <!-- Emergency Ride Alert Banner (Hidden by default, shown if priority === 'emergency') -->
        <div id="emergency-banner" class="emergency-banner" style="display: none;">
            <div style="display: flex; align-items: center; gap: 0.65rem;">
                <span class="emergency-badge"><i class="fa-solid fa-truck-medical"></i> MEDICAL EMERGENCY</span>
                <span style="font-size: 0.85rem; font-weight: 700; color: #991b1b;" id="emergency-hospital-name">Destination: Hospital</span>
            </div>
            <div style="display: flex; align-items: center; gap: 0.5rem;">
                <button type="button" id="btn-share-location" class="btn btn-secondary" style="width: auto; padding: 0.35rem 0.75rem; font-size: 0.775rem; background: #ffffff; border-color: #fca5a5; color: #991b1b;">
                    <i class="fa-solid fa-share-nodes"></i> Share Live Location (Simulated)
                </button>
                <a href="tel:108" class="btn btn-danger" style="width: auto; padding: 0.35rem 0.75rem; font-size: 0.775rem; background: #dc2626; border-color: #dc2626; text-decoration: none;">
                    <i class="fa-solid fa-phone"></i> Call 108
                </a>
            </div>
            <div style="width: 100%; font-size: 0.72rem; color: #b91c1c; opacity: 0.9; margin-top: 0.2rem;">
                <i class="fa-solid fa-circle-info"></i> Prototype notice: This simulation does not contact real emergency services. Nearest Cab/SUV dispatched by distance.
            </div>
        </div>

        <!-- Driver 100m Arrival Alert Banner -->
        <div id="driver-arrived-alert" style="display: none; background: #ecfdf5; border: 2px solid #10b981; border-radius: var(--radius-md); padding: 0.85rem 1rem; margin-bottom: 1rem; align-items: center; justify-content: space-between; box-shadow: var(--shadow-sm);">
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <i class="fa-solid fa-bell fa-shake" style="color: #059669; font-size: 1.5rem;"></i>
                <div>
                    <strong style="color: #065f46; font-size: 0.95rem; display: block;" id="driver-arrived-title">Driver has reached the pickup point!</strong>
                    <span style="font-size: 0.8rem; color: #047857;" id="driver-arrived-subtitle">Please meet your driver at the pickup location.</span>
                </div>
            </div>
            <span class="sim-badge" style="background: #10b981; color: white; font-weight: 800;">ARRIVED</span>
        </div>

        <!-- Stepper Card -->
        <div class="card" style="margin-bottom: 1.5rem; padding-bottom: 0.75rem;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                <span style="font-weight: 700; color: var(--slate-800); font-size: 0.95rem;">
                    <i class="fa-solid fa-signal" style="color: var(--primary);"></i> Ride Status: <span id="current-status-badge" class="status-pill status-requested">Loading...</span>
                    <span id="ride-vehicle-pill" class="capacity-pill" style="margin-left: 0.4rem; text-transform: uppercase;">CAB</span>
                </span>
                <span id="live-poll-indicator" style="font-size: 0.75rem; color: var(--slate-500);">
                    <i class="fa-solid fa-rotate fa-spin" style="color: var(--primary);"></i> Live sync 3s
                </span>
            </div>

            <!-- 5-Step Stepper -->
            <div class="stepper" id="ride-stepper">
                <div class="stepper-progress" id="stepper-progress" style="width: 0%;"></div>

                <div class="step-item active" id="step-1">
                    <div class="step-circle"><i class="fa-solid fa-paper-plane"></i></div>
                    <div class="step-label">Requested</div>
                </div>

                <div class="step-item" id="step-2">
                    <div class="step-circle"><i class="fa-solid fa-check"></i></div>
                    <div class="step-label">Accepted</div>
                </div>

                <div class="step-item" id="step-3">
                    <div class="step-circle"><i class="fa-solid fa-car"></i></div>
                    <div class="step-label">Arriving</div>
                </div>

                <div class="step-item" id="step-4">
                    <div class="step-circle"><i class="fa-solid fa-location-arrow"></i></div>
                    <div class="step-label">Ongoing</div>
                </div>

                <div class="step-item" id="step-5">
                    <div class="step-circle"><i class="fa-solid fa-flag-checkered"></i></div>
                    <div class="step-label">Completed</div>
                </div>
            </div>
        </div>

        <!-- Main Tracking Split Grid -->
        <div class="booking-grid">
            
            <!-- Left Column: Driver Card, Accordion, Timeline, Cancellation -->
            <div>

                <!-- Route Deviation Alert Banner -->
                <div id="deviation-alert-banner" style="display: none; background: #fee2e2; border: 2px solid #ef4444; border-radius: var(--radius-md); padding: 0.85rem 1rem; margin-bottom: 1rem; align-items: center; justify-content: space-between; box-shadow: var(--shadow-sm);">
                    <div style="display: flex; align-items: center; gap: 0.6rem;">
                        <i class="fa-solid fa-route" style="color: var(--danger); font-size: 1.4rem;"></i>
                        <div>
                            <strong style="color: #991b1b; font-size: 0.85rem; display: block;">Route Deviation Detected (&gt;1 km off planned route)</strong>
                            <span style="font-size: 0.75rem; color: #7f1d1d;">Driver has deviated from the standard navigation path. Please verify your safety.</span>
                        </div>
                    </div>
                    <button type="button" class="btn" style="background: var(--danger); color: white; font-weight: 800; font-size: 0.775rem; padding: 0.4rem 0.75rem; flex-shrink: 0;" onclick="triggerEmergencySosFromDeviation()">
                        <i class="fa-solid fa-triangle-exclamation"></i> Trigger SOS
                    </button>
                </div>

                <!-- Requested State: Finding your driver countdown -->
                <div class="card" id="requested-state-card" style="display: none; margin-bottom: 1rem; padding: 1.25rem; border-color: #c7d2fe; background: #f5f3ff;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div style="display: flex; align-items: center; gap: 0.6rem;">
                            <i class="fa-solid fa-satellite-dish fa-spin" style="color: var(--primary); font-size: 1.25rem;"></i>
                            <strong style="color: var(--slate-900); font-size: 0.95rem;">Finding your driver...</strong>
                        </div>
                        <span class="sim-badge" id="requested-drivers-count" style="background: #e0e7ff; color: #4338ca; font-size: 0.725rem;">Offering candidate...</span>
                    </div>
                    <p style="font-size: 0.8rem; color: var(--slate-600); margin: 0.4rem 0 0.2rem 0;">
                        RideMatch MCDA Allocator is matching the optimal nearby vehicle.
                    </p>
                    <div class="offer-countdown-bar-wrap">
                        <div class="offer-countdown-progress" id="offer-countdown-progress" style="width: 100%;"></div>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 0.75rem; color: var(--slate-500);">
                        <span>Current driver response window</span>
                        <span id="offer-countdown-timer" style="font-weight: 700; color: var(--primary);">15s</span>
                    </div>
                </div>

                <!-- Driver Card -->
                <div class="driver-card" id="driver-card" style="flex-direction: column; align-items: stretch;">
                    <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                        <div style="display: flex; align-items: center; gap: 1rem;">
                            <div class="driver-avatar" id="driver-avatar">
                                <i class="fa-solid fa-user"></i>
                            </div>
                            <div class="driver-info">
                                <h4 id="driver-name">Finding optimal driver...</h4>
                                <div class="driver-vehicle" id="driver-vehicle">RideMatch Allocator is optimizing match</div>
                                <div style="display: flex; align-items: center; gap: 0.4rem; margin-top: 0.25rem; flex-wrap: wrap;">
                                    <span class="driver-plate" id="driver-plate">MATCHING</span>
                                    <span class="capacity-pill" id="driver-vehicle-badge" style="text-transform: uppercase;">CAB</span>
                                    <span class="badge-cab" id="driver-women-verified-badge" style="display: none; background: #fce7f3; color: #9d174d; font-weight: 800; font-size: 0.72rem; padding: 0.15rem 0.5rem; border-radius: 4px;">
                                        <i class="fa-solid fa-venus"></i> Verified Woman Driver
                                    </span>
                                </div>
                                <div class="driver-rating" id="driver-rating">
                                    <i class="fa-solid fa-star"></i> <span>5.0</span>
                                </div>
                            </div>
                        </div>
                        <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 0.5rem;">
                            <div class="eta-pill" id="eta-pill">
                                <div class="eta-val" id="driver-eta-val">--</div>
                                <div class="eta-lbl">Pickup ETA</div>
                            </div>
                            <a id="btn-call-driver" href="tel:9876543210" class="btn btn-secondary" style="display: none; padding: 0.35rem 0.65rem; font-size: 0.775rem; width: auto; background: white; border-color: #86efac; color: #166534; text-decoration: none;">
                                <i class="fa-solid fa-phone" style="color: #22c55e;"></i> Call Driver
                            </a>
                        </div>
                    </div>

                    <!-- Quick Message to Driver Chips (Accepted/Arriving) -->
                    <div id="driver-quick-messages-wrap" style="display: none; width: 100%; margin-top: 0.75rem; padding-top: 0.6rem; border-top: 1px solid var(--slate-100);">
                        <div style="font-size: 0.75rem; font-weight: 700; color: var(--slate-600); margin-bottom: 0.35rem;">
                            <i class="fa-regular fa-comment-dots" style="color: var(--primary);"></i> Quick Message to Driver:
                        </div>
                        <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                            <button type="button" class="btn-tip-pill btn-quick-msg" data-msg="I'm waiting at the main gate">🚪 At the gate</button>
                            <button type="button" class="btn-tip-pill btn-quick-msg" data-msg="Wearing a black jacket">🧥 Wearing black</button>
                            <button type="button" class="btn-tip-pill btn-quick-msg" data-msg="Please turn on AC when you arrive">❄️ AC on please</button>
                            <button type="button" class="btn-tip-pill btn-quick-msg" data-msg="Take the service road entrance">🛣️ Service road</button>
                        </div>
                    </div>
                </div>

                <!-- Ride Start PIN & Live Trip Sharing Card -->
                <div class="card" id="ride-safety-card" style="display: none; padding: 1.15rem; border: 1.5px solid #bbf7d0; background: #f0fdf4; margin-bottom: 1rem;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 0.75rem; font-weight: 800; text-transform: uppercase; color: #166534; display: flex; align-items: center; gap: 0.4rem;">
                            <i class="fa-solid fa-shield-halved" style="color: #16a34a;"></i> Trip Safety Protection
                        </span>
                        <span class="sim-badge" style="background: #dcfce7; color: #15803d; font-size: 0.7rem;">Active</span>
                    </div>

                    <!-- 4-digit PIN -->
                    <div style="margin-top: 0.65rem; display: flex; align-items: center; justify-content: space-between; background: white; border: 1px solid #bbf7d0; border-radius: var(--radius-md); padding: 0.6rem 0.9rem;">
                        <div>
                            <div style="font-size: 0.75rem; color: var(--slate-700); font-weight: 700;">Ride Start PIN</div>
                            <div style="font-size: 0.725rem; color: var(--slate-500);">Provide to driver to verify &amp; begin trip</div>
                        </div>
                        <div id="ride-start-pin" style="font-size: 1.6rem; font-weight: 900; color: #166534; letter-spacing: 3px;">
                            ----
                        </div>
                    </div>

                    <!-- Live Trip Sharing Buttons -->
                    <div style="margin-top: 0.75rem;">
                        <div style="font-size: 0.75rem; color: var(--slate-700); font-weight: 700; margin-bottom: 0.35rem;">
                            Live Trip Sharing Link
                        </div>
                        <div style="display: flex; gap: 0.45rem;">
                            <a id="btn-share-whatsapp" href="#" target="_blank" class="btn" style="flex: 1; background: #22c55e; color: white; font-size: 0.775rem; padding: 0.4rem 0.5rem; text-align: center;">
                                <i class="fa-brands fa-whatsapp"></i> WhatsApp
                            </a>
                            <a id="btn-share-sms" href="#" class="btn" style="flex: 1; background: var(--slate-800); color: white; font-size: 0.775rem; padding: 0.4rem 0.5rem; text-align: center;">
                                <i class="fa-solid fa-comment-sms"></i> SMS
                            </a>
                            <button type="button" id="btn-copy-track-link" class="btn btn-secondary" style="font-size: 0.775rem; padding: 0.4rem 0.6rem;" title="Copy Public Tracking Link">
                                <i class="fa-solid fa-copy"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- "Why This Driver?" Expandable MCDA Score Breakdown Accordion -->
                <div class="accordion" id="alloc-accordion">
                    <div class="accordion-header" id="alloc-accordion-header">
                        <span>
                            <i class="fa-solid fa-chart-pie" style="color: var(--primary); margin-right: 0.35rem;"></i>
                            Why this driver? (Allocation Breakdown)
                        </span>
                        <i class="fa-solid fa-chevron-down" id="accordion-arrow"></i>
                    </div>
                    <div class="accordion-content" id="alloc-accordion-content">
                        <p style="font-size: 0.8rem; color: var(--slate-600); margin-bottom: 0.85rem;">
                            The RideMatch Allocator evaluated all active candidates of this vehicle type using weighted multi-criteria ranking:
                        </p>

                        <!-- Score breakdown cards -->
                        <div class="score-breakdown-grid">
                            <div class="score-box">
                                <div class="score-title">Composite Score</div>
                                <div class="score-val" id="score-total" style="color: var(--primary);">--%</div>
                                <div class="score-weight">Total Rank #1</div>
                            </div>
                            <div class="score-box">
                                <div class="score-title">Distance</div>
                                <div class="score-val" id="score-dist">--</div>
                                <div class="score-weight">Weight: 35%</div>
                            </div>
                            <div class="score-box">
                                <div class="score-title">Pickup ETA</div>
                                <div class="score-val" id="score-eta">--</div>
                                <div class="score-weight">Weight: 25%</div>
                            </div>
                            <div class="score-box">
                                <div class="score-title">Workload Balance</div>
                                <div class="score-val" id="score-workload">--</div>
                                <div class="score-weight">Weight: 15%</div>
                            </div>
                            <div class="score-box">
                                <div class="score-title">Acceptance History</div>
                                <div class="score-val" id="score-acceptance">--</div>
                                <div class="score-weight">Weight: 15%</div>
                            </div>
                            <div class="score-box">
                                <div class="score-title">Driver Idle Time</div>
                                <div class="score-val" id="score-idle">--</div>
                                <div class="score-weight">Weight: 10%</div>
                            </div>
                        </div>

                        <!-- Candidate Comparison Preview -->
                        <div style="font-size: 0.775rem; font-weight: 700; color: var(--slate-700); margin-bottom: 0.4rem; text-transform: uppercase;">
                            Evaluated Candidate Drivers
                        </div>
                        <div id="candidates-table-wrap" style="max-height: 150px; overflow-y: auto; font-size: 0.775rem;">
                            <!-- Dynamically populated candidate list -->
                        </div>

                        <!-- Allocation Comparison: Nearest Driver vs Our Choice (Requirement 2) -->
                        <div class="allocation-comparison-box" id="allocation-comparison-box" style="display: none;">
                            <div class="comparison-table-title">
                                <i class="fa-solid fa-code-compare" style="color: var(--primary);"></i>
                                Nearest Driver vs. Our Choice
                            </div>
                            <div class="comparison-table-wrap">
                                <table class="comparison-table">
                                    <thead>
                                        <tr>
                                            <th>Metric</th>
                                            <th>Nearest Driver</th>
                                            <th class="highlight-choice">Our Choice (Selected)</th>
                                        </tr>
                                    </thead>
                                    <tbody id="comparison-table-tbody">
                                        <tr>
                                            <td>Driver</td>
                                            <td id="comp-near-name">--</td>
                                            <td id="comp-our-name" class="highlight-choice">--</td>
                                        </tr>
                                        <tr>
                                            <td>Distance</td>
                                            <td id="comp-near-dist">-- km</td>
                                            <td id="comp-our-dist" class="highlight-choice">-- km</td>
                                        </tr>
                                        <tr>
                                            <td>Pickup ETA</td>
                                            <td id="comp-near-eta">-- min</td>
                                            <td id="comp-our-eta" class="highlight-choice">-- min</td>
                                        </tr>
                                        <tr>
                                            <td>Rides Today</td>
                                            <td id="comp-near-rides">--</td>
                                            <td id="comp-our-rides" class="highlight-choice">--</td>
                                        </tr>
                                        <tr>
                                            <td>Acceptance Rate</td>
                                            <td id="comp-near-acc">--%</td>
                                            <td id="comp-our-acc" class="highlight-choice">--%</td>
                                        </tr>
                                        <tr>
                                            <td>MCDA Score</td>
                                            <td id="comp-near-score">--%</td>
                                            <td id="comp-our-score" class="highlight-choice">--%</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div id="comparison-explanation" class="comparison-explanation">
                                <i class="fa-solid fa-quote-left" style="color: var(--primary); margin-right: 0.35rem;"></i>
                                <span id="comparison-explanation-text">Analyzing driver criteria...</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Event Timeline Card -->
                <div class="card" style="margin-bottom: 1.25rem;">
                    <div class="card-header" style="margin-bottom: 0.5rem;">
                        <h3 class="card-title" style="font-size: 1rem;">
                            <i class="fa-solid fa-timeline" style="color: var(--primary);"></i> Ride Audit Timeline
                        </h3>
                        <span style="font-size: 0.75rem; color: var(--slate-400);">Event Log</span>
                    </div>
                    <div class="timeline" id="events-timeline">
                        <!-- Dynamically populated from ride_events -->
                    </div>
                </div>

                <!-- Trip Completion Receipt Card (Hidden until completed) -->
                <div class="card" id="completion-card" style="display: none; border-color: var(--success-border); background: var(--success-light); margin-bottom: 1.25rem;">
                    <div style="text-align: center; padding: 0.5rem 0;">
                        <i class="fa-solid fa-circle-check" style="font-size: 2.2rem; color: var(--success); margin-bottom: 0.5rem;"></i>
                        <h3 style="color: #065f46; font-size: 1.25rem; font-weight: 800;">Trip Completed</h3>
                        <p style="font-size: 0.85rem; color: #047857; margin-bottom: 1rem;">Hope you enjoyed your journey across Mysuru!</p>

                        <!-- Full Itemized Fare Breakdown -->
                        <div style="background: #ffffff; border-radius: var(--radius-md); padding: 1rem; border: 1px solid var(--success-border); margin-bottom: 1rem; text-align: left;">
                            <div class="fare-row"><span>Base Fare:</span><strong id="receipt-base-fare">₹--</strong></div>
                            <div class="fare-row"><span>Distance Charge (<span id="receipt-distance">-- km</span>):</span><strong id="receipt-dist-fare">₹--</strong></div>
                            <div class="fare-row"><span>Time Charge (<span id="receipt-duration">-- min</span>):</span><strong id="receipt-time-fare">₹--</strong></div>
                            <div class="fare-row" id="receipt-surge-row" style="display: none;"><span>Surge Multiplier (<span id="receipt-surge-val">1.2x</span>):</span><strong style="color: #dc2626;" id="receipt-surge-fare">+₹--</strong></div>
                            <div class="fare-row" id="receipt-pool-row" style="display: none;"><span>Carpool Discount (25% off):</span><strong style="color: #16a34a;" id="receipt-pool-fare">-₹--</strong></div>
                            <div class="fare-row" style="border-top: 1.5px solid var(--slate-200); margin-top: 0.4rem; padding-top: 0.4rem;">
                                <span>Total Paid:</span>
                                <strong style="color: var(--primary-dark); font-size: 1.35rem;" id="receipt-fare">₹--</strong>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 0.6rem; padding: 0.45rem 0.75rem; background: #f8fafc; border-radius: 6px; font-size: 0.8rem;">
                                <span>Payment: <strong id="receipt-pay-method">Cash</strong></span>
                                <span id="receipt-pay-status-pill" class="badge-cab" style="background: #dcfce7; color: #166534; font-weight: 800;">PAID</span>
                            </div>
                            <div id="receipt-pay-ref-wrap" style="display: none; font-size: 0.75rem; color: var(--slate-500); margin-top: 0.35rem;">
                                Reference: <code id="receipt-pay-ref" style="font-weight: 700; color: #4338ca;">UPI-MYSR-XXXXX</code>
                            </div>
                        </div>

                        <!-- 1-5 Star Driver Rating Widget -->
                        <div style="background: white; border: 1px solid var(--slate-200); border-radius: var(--radius-md); padding: 1rem; margin-bottom: 1rem; text-align: center;">
                            <h4 style="font-size: 0.95rem; margin-bottom: 0.2rem; color: var(--slate-800);">Rate Your Driver</h4>
                            <p style="font-size: 0.775rem; color: var(--slate-500); margin-bottom: 0.4rem;">How was your trip with <span id="rating-driver-name" style="font-weight: 700;">Driver</span>?</p>
                            
                            <div class="driver-star-rating" id="driver-star-rating">
                                <i class="fa-solid fa-star active" data-rating="1"></i>
                                <i class="fa-solid fa-star active" data-rating="2"></i>
                                <i class="fa-solid fa-star active" data-rating="3"></i>
                                <i class="fa-solid fa-star active" data-rating="4"></i>
                                <i class="fa-solid fa-star active" data-rating="5"></i>
                            </div>
                            <div id="rating-feedback-msg" style="font-size: 0.8rem; font-weight: 700; color: #d97706; margin-bottom: 0.6rem;">Great 5.0 ★ trip!</div>
                            
                            <!-- Optional Tip Buttons -->
                            <div style="border-top: 1px solid var(--slate-100); padding-top: 0.6rem; margin-top: 0.6rem;">
                                <span style="font-size: 0.775rem; font-weight: 700; color: var(--slate-700);">Add a Driver Tip (Optional):</span>
                                <div class="tip-pill-group" id="tip-pill-group">
                                    <button type="button" class="btn-tip-pill" data-tip="10">₹10</button>
                                    <button type="button" class="btn-tip-pill" data-tip="20">₹20</button>
                                    <button type="button" class="btn-tip-pill" data-tip="50">₹50</button>
                                    <button type="button" class="btn-tip-pill selected" data-tip="0">No Tip</button>
                                </div>
                            </div>

                            <button type="button" id="btn-submit-rating" class="btn btn-primary" style="margin-top: 0.85rem; width: 100%;">
                                <i class="fa-solid fa-star"></i> Submit Rating &amp; Tip
                            </button>
                            <div id="rating-done-alert" style="display: none; margin-top: 0.6rem; font-size: 0.825rem; color: #166534; font-weight: 700;">
                                <i class="fa-solid fa-circle-check"></i> Rating &amp; Tip submitted! Driver rating updated.
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div style="display: flex; gap: 0.5rem; justify-content: center;">
                            <button type="button" id="btn-view-receipt-modal" class="btn btn-secondary" style="flex: 1; background: white;">
                                <i class="fa-solid fa-file-invoice"></i> View Receipt
                            </button>
                            <a href="<?php echo $base_url; ?>/passenger/book.php" id="btn-book-again-completed" class="btn btn-primary" style="flex: 1; background: var(--success); border-color: var(--success);">
                                <i class="fa-solid fa-rotate-right"></i> Book Again
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Cancelled State Card -->
                <div class="card" id="cancelled-state-card" style="display: none; border-color: #fca5a5; background: #fef2f2; margin-bottom: 1.25rem;">
                    <div style="text-align: center; padding: 0.5rem 0;">
                        <i class="fa-solid fa-circle-xmark" style="font-size: 2.2rem; color: var(--danger); margin-bottom: 0.5rem;"></i>
                        <h3 style="color: #991b1b; font-size: 1.2rem; font-weight: 800;">Ride Cancelled</h3>
                        <p style="font-size: 0.85rem; color: #b91c1c; margin-bottom: 0.75rem;" id="cancelled-reason-text">The ride has been cancelled.</p>
                        
                        <div style="background: white; border-radius: var(--radius-md); padding: 0.85rem; border: 1px solid #fecaca; margin-bottom: 1rem; text-align: left; font-size: 0.825rem;">
                            <div class="fare-row"><span>Cancelled By:</span><strong id="cancelled-by-text" style="text-transform: capitalize;">Passenger</strong></div>
                            <div class="fare-row"><span>Cancellation Policy:</span><strong id="cancellation-fee-text" style="color: #991b1b;">Free (Within 2 min)</strong></div>
                        </div>

                        <a href="#" id="btn-rebook-cancelled" class="btn btn-primary" style="background: #dc2626; border-color: #dc2626; width: 100%;">
                            <i class="fa-solid fa-arrow-rotate-right"></i> Book Again With Same Locations
                        </a>
                    </div>
                </div>

                <!-- Ongoing Status Locked Alert (shown when ongoing) -->
                <div id="ongoing-locked-msg" style="display: none; background: #eff6ff; border: 1.5px solid #bfdbfe; border-radius: var(--radius-md); padding: 0.85rem; text-align: center; font-size: 0.825rem; color: #1e40af; margin-bottom: 1rem;">
                    <i class="fa-solid fa-route" style="color: var(--primary);"></i> <strong>Trip in Progress:</strong> Heading to your destination. Cancellation is locked.
                </div>

                <!-- Cancel Ride Action Button -->
                <div id="cancel-action-wrap">
                    <button type="button" id="btn-cancel-ride" class="btn btn-danger" style="background: #ffffff; color: var(--danger); border-color: #fca5a5;">
                        <i class="fa-solid fa-ban"></i> Cancel Ride Request
                    </button>
                    <p style="font-size: 0.75rem; color: var(--slate-500); text-align: center; margin-top: 0.4rem;">
                        Free cancellation allowed within 2 minutes of booking
                    </p>
                </div>

            </div>

            <!-- Right Column: Live Map & Dev Simulation Controls -->
            <div>

                <!-- Dev Simulation Controls Floating Strip -->
                <div class="dev-sim-bar">
                    <div class="dev-sim-title">
                        <i class="fa-solid fa-microchip"></i>
                        <span>Simulation Controls (Test Driver Lifecycle Without Driver App)</span>
                    </div>
                    <div class="dev-btn-group">
                        <button type="button" class="btn-sim" onclick="simulateAction('accept')">
                            <i class="fa-solid fa-check"></i> Driver Accepts
                        </button>
                        <button type="button" class="btn-sim" onclick="simulateAction('arriving')">
                            <i class="fa-solid fa-car-side"></i> Driver Arrives
                        </button>
                        <button type="button" class="btn-sim" onclick="simulateAction('start')">
                            <i class="fa-solid fa-road"></i> Start Trip (Ongoing)
                        </button>
                        <button type="button" class="btn-sim" onclick="simulateAction('complete')">
                            <i class="fa-solid fa-flag-checkered"></i> Complete Trip
                        </button>
                        <button type="button" class="btn-sim sim-reject" onclick="simulateAction('reject')">
                            <i class="fa-solid fa-times"></i> Reject (Reassign)
                        </button>
                        <button type="button" class="btn-sim sim-reject" onclick="simulateAction('ignore')">
                            <i class="fa-solid fa-hourglass-end"></i> Timeout (Reassign)
                        </button>
                        <button type="button" class="btn-sim" style="background:#fef2f2; border-color:#fca5a5; color:#991b1b;" onclick="window.simulateRouteDeviation && window.simulateRouteDeviation()">
                            <i class="fa-solid fa-route"></i> Simulate Deviation (&gt;1km)
                        </button>
                        <button type="button" class="btn-sim" style="background:#fdf2f8; border-color:#fbcfe8; color:#9d174d;" onclick="window.triggerSafetyCheckinModal && window.triggerSafetyCheckinModal()">
                            <i class="fa-solid fa-heart-pulse"></i> Test Check-in
                        </button>
                    </div>
                </div>

                <!-- Live Leaflet Map -->
                <div class="map-container" style="height: 580px;">
                    <div id="live-map"></div>
                </div>

            </div>

        </div>
    </div>

    <!-- Periodic Safety Check-in Modal -->
    <div id="safety-checkin-modal" class="modal-overlay" style="display: none;">
        <div class="modal-dialog" style="max-width: 380px; text-align: center; padding: 1.75rem 1.25rem;">
            <div style="width: 60px; height: 60px; border-radius: 50%; background: #fee2e2; color: var(--danger); display: flex; align-items: center; justify-content: center; font-size: 1.75rem; margin: 0 auto 0.85rem auto;">
                <i class="fa-solid fa-heart-pulse"></i>
            </div>
            <h3 style="font-size: 1.15rem; font-weight: 800; color: var(--slate-900); margin-bottom: 0.35rem;">
                Safety Check-in: Are you safe?
            </h3>
            <p style="font-size: 0.825rem; color: var(--slate-600); margin-bottom: 1.25rem;">
                Trip safety monitoring active. Please confirm your well-being within <span id="checkin-timer-count" style="font-weight: 800; color: var(--danger);">60</span>s.
            </p>
            <div style="display: flex; flex-direction: column; gap: 0.6rem;">
                <button type="button" id="btn-checkin-safe" class="btn" style="background: #22c55e; color: white; font-weight: 800; padding: 0.7rem;">
                    <i class="fa-solid fa-circle-check"></i> Yes, I am Safe
                </button>
                <button type="button" id="btn-checkin-help" class="btn" style="background: #dc2626; color: white; font-weight: 800; padding: 0.7rem;">
                    <i class="fa-solid fa-triangle-exclamation"></i> I Need Help (Trigger SOS)
                </button>
            </div>
        </div>
    </div>

    <!-- Printable / Styled Receipt Modal -->
    <div id="receipt-modal" class="upi-modal-overlay" style="display: none;">
        <div class="receipt-modal-card">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1.5px solid var(--slate-200); padding-bottom: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <h3 style="margin: 0; font-size: 1.15rem; color: var(--slate-900); font-weight: 800;">
                        <i class="fa-solid fa-car-side" style="color: var(--primary);"></i> RideMatch Receipt
                    </h3>
                    <span style="font-size: 0.75rem; color: var(--slate-500);">Mysuru Urban Mobility Prototype</span>
                </div>
                <button type="button" style="background: none; border: none; font-size: 1.25rem; color: var(--slate-400); cursor: pointer;" onclick="document.getElementById('receipt-modal').style.display='none'">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            
            <div style="font-size: 0.825rem; color: var(--slate-700); line-height: 1.6; margin-bottom: 0.85rem;">
                <div style="display: flex; justify-content: space-between;"><span>Ride ID:</span><strong id="modal-receipt-id">#<?php echo $rideId; ?></strong></div>
                <div style="display: flex; justify-content: space-between;"><span>Date:</span><span id="modal-receipt-date">--</span></div>
                <div style="display: flex; justify-content: space-between;"><span>Vehicle:</span><span id="modal-receipt-vehicle">--</span></div>
                <div style="display: flex; justify-content: space-between;"><span>Driver:</span><span id="modal-receipt-driver">--</span></div>
            </div>

            <div style="background: #f8fafc; border-radius: 6px; padding: 0.75rem; font-size: 0.8rem; margin-bottom: 0.85rem; border: 1px solid var(--slate-200);">
                <div style="margin-bottom: 0.35rem;"><strong>Pickup:</strong> <span id="modal-receipt-pickup">--</span></div>
                <div><strong>Destination:</strong> <span id="modal-receipt-drop">--</span></div>
            </div>

            <div style="font-size: 0.825rem; margin-bottom: 1rem; border-top: 1px dashed var(--slate-300); padding-top: 0.75rem;" id="modal-receipt-breakdown">
                <!-- Itemized lines populated by JS -->
            </div>

            <div style="display: flex; gap: 0.5rem;">
                <button type="button" class="btn btn-secondary" onclick="window.print()" style="flex: 1;">
                    <i class="fa-solid fa-print"></i> Print
                </button>
                <button type="button" class="btn btn-primary" onclick="document.getElementById('receipt-modal').style.display='none'" style="flex: 1;">
                    Close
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
        const RIDE_ID = <?php echo (int) $rideId; ?>;
        const CSRF_TOKEN = <?php echo json_encode($csrf_token); ?>;
    </script>
    <!-- Shared RideActions Module -->
    <script src="<?php echo $base_url; ?>/assets/js/ride_actions.js"></script>
    <script src="<?php echo $base_url; ?>/assets/js/ride.js"></script>
    <!-- Global Floating SOS Sheet -->
    <script src="<?php echo $base_url; ?>/assets/js/sos_sheet.js"></script>
    <!-- Ride Assistant Voice & Text Chatbot -->
    <script src="<?php echo $base_url; ?>/assets/js/chatbot.js"></script>
</body>
</html>
