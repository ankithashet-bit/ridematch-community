<?php
/**
 * RideMatch - Passenger Ride Assistant Chatbot API (Voice & Text)
 * POST /api/chatbot.php
 *
 * Implements a complete multi-lingual conversational AI assistant (English, Kannada, Hindi)
 * capable of end-to-end ride booking, multi-slot extraction, live ride tracking,
 * fare calculation, simulated UPI & Cash payment, cancellation, SOS, and history.
 */

header('Content-Type: application/json; charset=utf-8');

// Error logging setup
ini_set('display_errors', '0');
error_reporting(E_ALL);

try {
    require_once __DIR__ . '/../config/db.php';
    require_once __DIR__ . '/../config/auth.php';
    require_once __DIR__ . '/../config/csrf.php';
    require_once __DIR__ . '/../config/fare.php';
    require_once __DIR__ . '/../config/allocator.php';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_error('Method Not Allowed. Use POST.', 405);
    }

    // 1. Authenticate Passenger
    $passenger = require_passenger_api();
    $passengerId = (int) $passenger['id'];
    $passengerGender = $passenger['gender'] ?? 'undisclosed';

    // 2. Rate Limiting: Max 30 messages/min per user
    $now = time();
    if (!isset($_SESSION['chat_rate_limit'])) {
        $_SESSION['chat_rate_limit'] = [];
    }
    $_SESSION['chat_rate_limit'] = array_filter($_SESSION['chat_rate_limit'], function ($ts) use ($now) {
        return ($now - $ts) < 60;
    });
    if (count($_SESSION['chat_rate_limit']) >= 30) {
        json_error('Rate limit reached (30 messages/minute). Please slow down a moment.', 429);
    }
    $_SESSION['chat_rate_limit'][] = $now;

    // 3. Parse Input
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: $_POST;

    $action  = trim($input['action'] ?? 'chat');
    $message = trim($input['message'] ?? '');
    $lang    = strtolower(trim($input['lang'] ?? 'en'));
    if (!in_array($lang, ['en', 'kn', 'hi'])) {
        $lang = 'en';
    }
    $state   = is_array($input['state'] ?? null) ? $input['state'] : [];
    $isElderly = !empty($input['elderly_mode']);

    $pdo = get_db_connection();

    // -------------------------------------------------------------------------
    // Landmark Dictionary (Mysuru)
    // -------------------------------------------------------------------------
    $landmarks = [
        'palace' => [
            'name'    => 'Mysore Palace, Agrahara',
            'lat'     => 12.3051,
            'lng'     => 76.6551,
            'aliases' => ['palace', 'mysore palace', 'mysuru palace', 'ಅರಮನೆ', 'ಮೈಸೂರು ಅರಮನೆ', 'ಪ್ಯಾಲೇಸ್', 'महल', 'मैसूर पैलेस']
        ],
        'railway_station' => [
            'name'    => 'Mysuru City Railway Station',
            'lat'     => 12.3160,
            'lng'     => 76.6444,
            'aliases' => ['station', 'railway station', 'mysore station', 'train station', 'ರೈಲ್ವೆ ನಿಲ್ದಾಣ', 'ಸ್ಟೇಷನ್', 'ಮೈಸೂರು ರೈಲ್ವೆ ನಿಲ್ದಾಣ', 'रेलवे स्टेशन', 'स्टेशन']
        ],
        'bus_stand' => [
            'name'    => 'Mysuru Suburb KSRTC Bus Stand',
            'lat'     => 12.3106,
            'lng'     => 76.6577,
            'aliases' => ['bus stand', 'suburb bus stand', 'ksrtc', 'ಬಸ್ ನಿಲ್ದಾಣ', 'ಸಬರ್ಬ್ ಬಸ್ ನಿಲ್ದಾಣ', 'बस स्टैंड', 'बस अड्डा']
        ],
        'zoo' => [
            'name'    => 'Sri Chamarajendra Zoological Gardens (Mysore Zoo)',
            'lat'     => 12.3021,
            'lng'     => 76.6660,
            'aliases' => ['zoo', 'mysore zoo', 'mysuru zoo', 'ಮೃಗಾಲಯ', 'ಮೈಸೂರು ಜೂ', 'ಜೂ', 'चिड़ियाघर', 'मैसूर जू']
        ],
        'chamundi_hill' => [
            'name'    => 'Chamundi Hill Temple',
            'lat'     => 12.2725,
            'lng'     => 76.6710,
            'aliases' => ['chamundi', 'chamundi hill', 'chamundeshwari', 'ಚಾಮುಂಡಿ ಬೆಟ್ಟ', 'ಚಾಮುಂಡಿ', 'ಚಾಮುಂಡೇಶ್ವರಿ', 'चामुंडी पहाड़ी', 'चामुंडी हिल']
        ],
        'apollo_hospital' => [
            'name'    => 'Apollo BGS Hospital, Kuvempunagar',
            'lat'     => 12.2858,
            'lng'     => 76.6278,
            'aliases' => ['apollo', 'apollo hospital', 'ಅಪೋಲೋ ಆಸ್ಪತ್ರೆ', 'ಅಪೋಲೋ', 'अपोलो अस्पताल', 'अपोलो']
        ],
        'columbia_asia' => [
            'name'    => 'Columbia Asia (Manipal) Hospital, Bannimantap',
            'lat'     => 12.3385,
            'lng'     => 76.6534,
            'aliases' => ['columbia asia', 'manipal hospital', 'ಕೊಲಂಬಿಯಾ ಏಷ್ಯಾ', 'ಮಣಿಪಾಲ್ ಆಸ್ಪತ್ರೆ', 'कोलंबिया एशिया', 'मणिपाल अस्पताल']
        ],
        'kr_hospital' => [
            'name'    => 'K.R. Hospital, Sayyaji Rao Road',
            'lat'     => 12.3138,
            'lng'     => 76.6499,
            'aliases' => ['kr hospital', 'k.r. hospital', 'city hospital', 'ಕೆಆರ್ ಆಸ್ಪತ್ರೆ', 'ಕೆ.ಆರ್. ಆಸ್ಪತ್ರೆ', 'केआर अस्पताल']
        ],
        'infosys' => [
            'name'    => 'Infosys Mysore Campus, Hebbal',
            'lat'     => 12.3590,
            'lng'     => 76.5940,
            'aliases' => ['infosys', 'hebbal', 'infosys campus', 'ಇನ್ಫೋಸಿಸ್', 'ಹೆಬ್ಬಾಳ', 'इंफोसिस', 'हेब्बल']
        ],
        'gokulam' => [
            'name'    => 'Gokulam 3rd Stage',
            'lat'     => 12.3275,
            'lng'     => 76.6265,
            'aliases' => ['gokulam', 'gokula', 'ಗೋಕುಲಂ', 'ಗೋಕುಲ', 'गोकुलम']
        ],
        'kuvempunagar' => [
            'name'    => 'Kuvempunagar Complex',
            'lat'     => 12.2890,
            'lng'     => 76.6320,
            'aliases' => ['kuvempunagar', 'kuvempu nagar', 'ಕುವೆಂಪುನಗರ', 'ಕುವೆಂಪು ನಗರ', 'कुवेम्पुनगर']
        ],
        'saraswathipuram' => [
            'name'    => 'Saraswathipuram Fire Brigade Road',
            'lat'     => 12.3030,
            'lng'     => 76.6350,
            'aliases' => ['saraswathipuram', 'ಸರಸ್ವತಿಪುರಂ', 'सरस्वतीपुरम']
        ]
    ];

    // Helper functions
    function find_matching_landmark(string $text, array $dict): ?array {
        $clean = mb_strtolower($text, 'UTF-8');
        foreach ($dict as $key => $data) {
            foreach ($data['aliases'] as $alias) {
                if (mb_strpos($clean, mb_strtolower($alias, 'UTF-8')) !== false) {
                    return [
                        'key'  => $key,
                        'name' => $data['name'],
                        'lat'  => $data['lat'],
                        'lng'  => $data['lng']
                    ];
                }
            }
        }
        return null;
    }

    function get_active_ride(PDO $pdo, int $passengerId): ?array {
        $stmt = $pdo->prepare("
            SELECT r.*, u.name AS driver_name, u.phone AS driver_phone, 
                   d.vehicle_model, d.plate, d.rating AS driver_rating, d.lat AS driver_lat, d.lng AS driver_lng
            FROM rides r
            LEFT JOIN drivers d ON r.driver_id = d.user_id
            LEFT JOIN users u ON r.driver_id = u.id
            WHERE r.passenger_id = :p_id 
              AND r.status IN ('requested', 'accepted', 'arriving', 'ongoing')
            ORDER BY r.id DESC LIMIT 1
        ");
        $stmt->execute([':p_id' => $passengerId]);
        return $stmt->fetch() ?: null;
    }

    function save_chat_msg(PDO $pdo, int $userId, string $role, string $msg, string $lang): void {
        try {
            $pdo->prepare("INSERT INTO chat_messages (user_id, role, message, lang) VALUES (:u, :r, :m, :l)")
                ->execute([':u' => $userId, ':r' => $role, ':m' => $msg, ':l' => $lang]);
        } catch (Exception $e) {}
    }

    // -------------------------------------------------------------------------
    // Clear History Action
    // -------------------------------------------------------------------------
    if ($action === 'clear_history' || strtolower($message) === 'clear chat') {
        try {
            $pdo->prepare("DELETE FROM chat_messages WHERE user_id = :u")->execute([':u' => $passengerId]);
        } catch (Exception $e) {}

        $reply = match($lang) {
            'kn' => "ಚಾಟ್ ಇತಿಹಾಸವನ್ನು ತೆರವುಗೊಳಿಸಲಾಗಿದೆ. ನಾನು ನಿಮಗೆ ಹೇಗೆ ಸಹಾಯ ಮಾಡಲಿ?",
            'hi' => "चैट इतिहास हटा दिया गया है। मैं आपकी क्या सहायता कर सकता हूँ?",
            default => "Chat history cleared. How can I help you today?"
        };
        json_response([
            'reply'         => $reply,
            'speak_text'    => $reply,
            'quick_replies' => ($lang === 'kn') ? ['ಕ್ಯಾಬ್ ಬುಕ್ ಮಾಡಿ', 'ಆಟೋ ಬುಕ್ ಮಾಡಿ', 'ನನ್ನ ಸವಾರಿ ಎಲ್ಲಿದೆ?', 'ಸಹಾಯ'] : (($lang === 'hi') ? ['कैब बुक करें', 'ऑटो बुक करें', 'मेरी सवारी कहाँ है?', 'मदद'] : ['Book a Cab', 'Book an Auto', 'Where is my driver?', 'Help']),
            'actions'       => [['type' => 'clear_ui']],
            'state'         => ['step' => 'idle']
        ]);
        exit;
    }

    // -------------------------------------------------------------------------
    // Action: Show History (Last 3 Rides)
    // -------------------------------------------------------------------------
    $lowerMsg = mb_strtolower($message, 'UTF-8');
    if ($action === 'show_history' || preg_match('/(history|past rides|last 3 rides|ಇತಿಹಾಸ|ಹಿಂದಿನ ಸವಾರಿ|पिछली सवारी|इतिहास)/ui', $lowerMsg)) {
        $histStmt = $pdo->prepare("
            SELECT id, pickup_text, drop_text, fare, vehicle_type, status, created_at, payment_method, payment_status
            FROM rides 
            WHERE passenger_id = :p_id 
            ORDER BY id DESC LIMIT 3
        ");
        $histStmt->execute([':p_id' => $passengerId]);
        $rides = $histStmt->fetchAll();

        if (empty($rides)) {
            $rep = match($lang) {
                'kn' => "ನಿಮ್ಮ ಖಾತೆಯಲ್ಲಿ ಯಾವುದೇ ಹಿಂದಿನ ಸವಾರಿಗಳಿಲ್ಲ.",
                'hi' => "आपके खाते में कोई पिछली सवारी नहीं है।",
                default => "You don't have any past rides recorded yet."
            };
        } else {
            $cards = [];
            foreach ($rides as $r) {
                $dateStr = date('d M, h:i A', strtotime($r['created_at']));
                $cards[] = "#{$r['id']}: {$r['pickup_text']} → {$r['drop_text']} (₹{$r['fare']}, " . ucfirst($r['vehicle_type']) . " - " . strtoupper($r['status']) . ")";
            }
            $rep = match($lang) {
                'kn' => "ನಿಮ್ಮ ಇತ್ತೀಚಿನ ಸವಾರಿಗಳು:\n" . implode("\n", $cards),
                'hi' => "आपकी हालिया सवारियाँ:\n" . implode("\n", $cards),
                default => "Here are your recent rides:\n" . implode("\n", $cards)
            };
        }
        json_response([
            'reply'         => $rep,
            'speak_text'    => $rep,
            'quick_replies' => ['Book a Cab', 'Where is my driver?', 'Help'],
            'state'         => $state
        ]);
        exit;
    }

    // -------------------------------------------------------------------------
    // Action: Live Ride Queries ("Where is my driver?", "Call driver", etc.)
    // -------------------------------------------------------------------------
    $activeRide = get_active_ride($pdo, $passengerId);

    if (preg_match('/(where|driver|status|track|eta|ಎಲ್ಲಿದ್ದಾರೆ|ಚಾಲಕ|ಸ್ಥಿತಿ|कहाँ|ड्राइवर|स्थिति)/ui', $lowerMsg)) {
        if ($activeRide) {
            $status = $activeRide['status'];
            $dName = $activeRide['driver_name'] ?: 'Driver';
            $plate = $activeRide['plate'] ?: 'KA-09';
            $vModel = $activeRide['vehicle_model'] ?: 'Vehicle';
            $eta = $activeRide['pickup_eta_min'] ?: 3;

            $reply = match($lang) {
                'kn' => "ನಿಮ್ಮ ಚಾಲಕ {$dName} ({$vModel}, {$plate}) ಸವಾರಿಗಾಗಿ ಬರುತ್ತಿದ್ದಾರೆ. ಅವರು ಸುಮಾರು {$eta} ನಿಮಿಷಗಳಲ್ಲಿ ಆಗಮಿಸಲಿದ್ದಾರೆ. ಪ್ರಸ್ತುತ ಸ್ಥಿತಿ: '{$status}'.",
                'hi' => "आपके ड्राइवर {$dName} ({$vModel}, {$plate}) आ रहे हैं। वे लगभग {$eta} मिनट में पहुँचेंगे। वर्तमान स्थिति: '{$status}'।",
                default => "Your driver {$dName} ({$vModel}, {$plate}) is on the way. Arriving in approximately {$eta} minutes. Current status: '{$status}'."
            };

            json_response([
                'reply'         => $reply,
                'speak_text'    => $reply,
                'quick_replies' => ['Call Driver', 'Send Message to Driver', 'Share Trip', 'Cancel Ride'],
                'actions'       => [
                    [
                        'type'    => 'ride_status_card',
                        'payload' => [
                            'ride_id'      => $activeRide['id'],
                            'driver_name'  => $dName,
                            'plate'        => $plate,
                            'vehicle_model'=> $vModel,
                            'eta'          => $eta,
                            'status'       => $status,
                            'start_pin'    => $activeRide['start_pin']
                        ]
                    ]
                ],
                'state'         => $state
            ]);
            exit;
        } else {
            $reply = match($lang) {
                'kn' => "ನೀವು ಪ್ರಸ್ತುತ ಯಾವುದೇ ಸಕ್ರಿಯ ಸವಾರಿಯನ್ನು ಹೊಂದಿಲ್ಲ. ನೀವು ಹೊಸ ಸವಾರಿಯನ್ನು ಬುಕ್ ಮಾಡಲು ಬಯಸುವಿರಾ?",
                'hi' => "आपके पास वर्तमान में कोई सक्रिय सवारी नहीं है। क्या आप एक नई सवारी बुक करना चाहते हैं?",
                default => "You do not have any active ride right now. Would you like to book one?"
            };
            json_response([
                'reply'         => $reply,
                'speak_text'    => $reply,
                'quick_replies' => ['Book a Cab', 'Book an Auto', 'Show Past Rides'],
                'state'         => ['step' => 'idle']
            ]);
            exit;
        }
    }

    // Call Driver Command
    if (preg_match('/(call|phone|contact|ಕರೆ|ಫೋನ್|कॉल|फोन)/ui', $lowerMsg)) {
        if ($activeRide && !empty($activeRide['driver_phone'])) {
            $phone = htmlspecialchars($activeRide['driver_phone']);
            $reply = match($lang) {
                'kn' => "ಚಾಲಕರನ್ನು ಸಂಪರ್ಕಿಸಲು ಕೆಳಗಿನ ಲಿಂಕ್ ಒತ್ತಿರಿ: {$phone}",
                'hi' => "ड्राइवर से बात करने के लिए यहाँ क्लिक करें: {$phone}",
                default => "You can call your driver directly: {$phone}"
            };
            json_response([
                'reply'      => $reply,
                'speak_text' => "Calling driver now.",
                'actions'    => [['type' => 'call_driver', 'payload' => ['phone' => $phone]]],
                'state'      => $state
            ]);
            exit;
        }
    }

    // Cancel Ride Command
    if (preg_match('/(cancel|stop ride|ಬೇಡ|ರದ್ದು|ರದ್ದುಮಾಡಿ|रद्द|रद्द करें)/ui', $lowerMsg) && ($state['step'] ?? '') !== 'await_confirm') {
        if ($activeRide) {
            $reply = match($lang) {
                'kn' => "ನೀವು ಸವಾರಿ #{$activeRide['id']} ಅನ್ನು ರದ್ದುಗೊಳಿಸಲು ಬಯಸುವಿರಾ? ಒಪ್ಪಿಗೆಯಾದ 2 ನಿಮಿಷಗಳ ಒಳಗೆ ರದ್ದುಗೊಳಿಸುವುದು ಉಚಿತವಾಗಿದೆ, ನಂತರ ₹30 ಶುಲ್ಕ ಅನ್ವಯಿಸುತ್ತದೆ. ರದ್ದುಗೊಳಿಸಲು 'ಖಚಿತ' ಎಂದು ಉತ್ತರಿಸಿ.",
                'hi' => "क्या आप सवारी #{$activeRide['id']} को रद्द करना चाहते हैं? 2 मिनट के भीतर रद्दीकरण निःशुल्क है, इसके बाद ₹30 शुल्क लागू होगा। रद्द करने के लिए 'हाँ रद्द करें' चुनें।",
                default => "Are you sure you want to cancel ride #{$activeRide['id']}? Cancellation is FREE within 2 minutes of driver acceptance, ₹30 fee applies afterwards. Reply CONFIRM to cancel."
            };
            $state['step'] = 'await_cancel_confirm';
            $state['cancel_ride_id'] = $activeRide['id'];

            json_response([
                'reply'         => $reply,
                'speak_text'    => $reply,
                'quick_replies' => ['Confirm Cancel', 'Keep Ride'],
                'state'         => $state
            ]);
            exit;
        }
    }

    // Confirm Cancellation
    if (($state['step'] ?? '') === 'await_cancel_confirm') {
        if (preg_match('/(confirm|yes|y|ಹೌದು|ಖಚಿತ|हाँ|रद्द)/ui', $lowerMsg)) {
            $cancelId = $state['cancel_ride_id'] ?? ($activeRide['id'] ?? null);
            if ($cancelId) {
                $pdo->prepare("UPDATE rides SET status = 'cancelled', cancelled_by = 'passenger', cancel_reason = 'Cancelled via Assistant', updated_at = NOW() WHERE id = :id")->execute([':id' => $cancelId]);
                if (!empty($activeRide['driver_id'])) {
                    $pdo->prepare("UPDATE drivers SET status = 'available' WHERE user_id = :d")->execute([':d' => $activeRide['driver_id']]);
                }
                $reply = match($lang) {
                    'kn' => "ಸವಾರಿ #{$cancelId} ಅನ್ನು ರದ್ದುಗೊಳಿಸಲಾಗಿದೆ. ಶುಲ್ಕ: ₹0.00. ನೀವು ಹೊಸ ಸವಾರಿಯನ್ನು ಬುಕ್ ಮಾಡಬಹುದು.",
                    'hi' => "सवारी #{$cancelId} रद्द कर दी गई है। शुल्क: ₹0.00। आप नई सवारी बुक कर सकते हैं।",
                    default => "Ride #{$cancelId} has been cancelled successfully. No fee charged. Tap below to book again."
                };
                json_response([
                    'reply'         => $reply,
                    'speak_text'    => $reply,
                    'quick_replies' => ['Book a Cab', 'Book an Auto', 'Home'],
                    'actions'       => [['type' => 'ride_cancelled', 'payload' => ['ride_id' => $cancelId]]],
                    'state'         => ['step' => 'idle']
                ]);
                exit;
            }
        } else {
            json_response([
                'reply'         => "Your ride remains active and driver is on the way.",
                'speak_text'    => "Your ride remains active.",
                'quick_replies' => ['Where is my driver?', 'Call Driver', 'Share Trip'],
                'state'         => ['step' => 'idle']
            ]);
            exit;
        }
    }

    // Share Trip Command
    if (preg_match('/(share|tracking link|ಲಿಂಕ್|ಹಂಚಿಕೊಳ್ಳಿ|शेयर|ट्रैकिंग लिंक)/ui', $lowerMsg)) {
        if ($activeRide && !empty($activeRide['share_token'])) {
            $shareUrl = get_base_url() . "/track.php?token=" . $activeRide['share_token'];
            $reply = match($lang) {
                'kn' => "ನಿಮ್ಮ ಲೈವ್ ಸವಾರಿ ಟ್ರ್ಯಾಕಿಂಗ್ ಲಿಂಕ್ ಇಲ್ಲಿದೆ:\n{$shareUrl}",
                'hi' => "यहाँ आपकी लाइव सवारी ट्रैकिंग लिंक है:\n{$shareUrl}",
                default => "Here is your live ride tracking link to share with family:\n{$shareUrl}"
            };
            json_response([
                'reply'         => $reply,
                'speak_text'    => "Live trip tracking link is ready.",
                'actions'       => [['type' => 'share_trip', 'payload' => ['url' => $shareUrl]]],
                'quick_replies' => ['Where is my driver?', 'Help'],
                'state'         => $state
            ]);
            exit;
        }
    }

    // Emergency SOS Command
    if (preg_match('/(help|emergency|accident|unsafe|sos|ಸಹಾಯ|ತುರ್ತು|ಆಪತ್ತು|ಕಾಪಾಡಿ|मदद|आपातकाल|खतरा|बचाओ)/ui', $lowerMsg)) {
        $reply = match($lang) {
            'kn' => "⚠️ ತುರ್ತು ಎಸ್‌ಒಎಸ್ (SOS) ಪತ್ತೆಯಾಗಿದೆ! ನೀವು ಈಗಲೇ ಹತ್ತಿರದ ಆಂಬ್ಯುಲೆನ್ಸ್ ಅಥವಾ ಪೊಲೀಸ್ ರಕ್ಷಣೆಯನ್ನು ಕಳುಹಿಸಲು ಬಯಸುವಿರಾ?",
            'hi' => "⚠️ आपात स्थिति (SOS) पहचानी गई! क्या आप अभी निकटतम एम्बुलेंस या पुलिस सहायता भेजना चाहते हैं?",
            default => "⚠️ Emergency detected! Do you want to dispatch the nearest emergency responder right now?"
        };
        $state['step'] = 'await_sos_confirm';
        json_response([
            'reply'         => $reply,
            'speak_text'    => "Emergency detected. Say Yes to dispatch help immediately.",
            'quick_replies' => ['Yes, Send Emergency Help', 'No, I am safe'],
            'state'         => $state
        ]);
        exit;
    }

    if (($state['step'] ?? '') === 'await_sos_confirm') {
        if (preg_match('/(yes|y|ಹೌದು|हाँ|help)/ui', $lowerMsg)) {
            json_response([
                'reply'      => "SOS Activated! Dispatching emergency response team to your current coordinates...",
                'speak_text' => "Emergency dispatched immediately.",
                'actions'    => [['type' => 'trigger_sos', 'payload' => ['sos_type' => 'medical']]],
                'state'      => ['step' => 'idle']
            ]);
            exit;
        } else {
            json_response([
                'reply'         => "Emergency alert cancelled. Glad you are safe.",
                'speak_text'    => "Emergency cancelled. Glad you are safe.",
                'quick_replies' => ['Book a Cab', 'Help'],
                'state'         => ['step' => 'idle']
            ]);
            exit;
        }
    }

    // -------------------------------------------------------------------------
    // One-Sentence Multi-Slot Extraction Parser
    // Examples:
    // "Take me from Mysore Palace to the railway station by auto, pay cash"
    // "Book cab from Kuvempunagar to Infosys"
    // "ಮೈಸೂರು ಅರಮನೆಯಿಂದ ರೈಲ್ವೆ ನಿಲ್ದಾಣಕ್ಕೆ ಆಟೋ ಬುಕ್ ಮಾಡಿ"
    // "मैसूर पैलेस से रेलवे स्टेशन ऑटो से ले चलो, कैश दूंगा"
    // -------------------------------------------------------------------------
    $extractedPickup = null;
    $extractedDrop   = null;
    $extractedVType  = null;
    $extractedPay    = null;

    // Detect vehicle type
    if (preg_match('/(bike|motorcycle|scooter|ಬೈಕ್|ದ್ವಿಚಕ್ರ|बाइक|मोटरसाइकिल)/ui', $lowerMsg)) {
        $extractedVType = 'bike';
    } elseif (preg_match('/(auto|rickshaw|tuktuk|ಆಟೋ|ಆಟೋರಿಕ್ಷಾ|ऑटो|रिक्शा)/ui', $lowerMsg)) {
        $extractedVType = 'auto';
    } elseif (preg_match('/(suv|prime suv|xl|ಎಸ್‌ಯುವಿ|ಎಸ್.ಯು.ವಿ|एसयूवी)/ui', $lowerMsg)) {
        $extractedVType = 'suv';
    } elseif (preg_match('/(cab|car|sedan|taxi|ಕ್ಯಾಬ್|ಕಾರು|ಟ್ಯಾಕ್ಸಿ|कैब|कार|टैक्सी)/ui', $lowerMsg)) {
        $extractedVType = 'cab';
    }

    // Detect payment
    if (preg_match('/(cash|driver cash|ನಗದು|ಕ್ಯಾಶ್|कैश|नकद)/ui', $lowerMsg)) {
        $extractedPay = 'Cash';
    } elseif (preg_match('/(upi|gpay|phonepe|paytm|bhim|online|ಯುಪಿಐ|ಆನ್‌ಲೈನ್|यूपीआई|ऑनलाइन)/ui', $lowerMsg)) {
        $extractedPay = 'UPI';
    }

    // Detect "From X to Y" patterns
    if (preg_match('/(?:from|pickup at|start at|ನಿಂದ|ಇಂದ|ಯಿಂದ|से)\s+([^,\.\n]+?)\s+(?:to|drop at|destination|ಗೆ|ಕ್ಕೆ|तक|को)\s+([^,\.\n]+)/ui', $message, $matches)) {
        $fromPart = trim($matches[1]);
        $toPart   = trim($matches[2]);
        $extractedPickup = find_matching_landmark($fromPart, $landmarks);
        $extractedDrop   = find_matching_landmark($toPart, $landmarks);
        if (!$extractedPickup) {
            $extractedPickup = ['name' => $fromPart, 'lat' => 12.3051, 'lng' => 76.6551];
        }
        if (!$extractedDrop) {
            $extractedDrop = ['name' => $toPart, 'lat' => 12.3160, 'lng' => 76.6444];
        }
    } elseif (preg_match('/([^,\.\n]+?)\s+(?:to|ಗೆ|ಕ್ಕೆ|तक)\s+([^,\.\n]+?)\s+(?:by|in|ನಿಂದ|से)/ui', $message, $matches)) {
        $pPart = trim($matches[1]);
        $dPart = trim($matches[2]);
        $extractedPickup = find_matching_landmark($pPart, $landmarks);
        $extractedDrop   = find_matching_landmark($dPart, $landmarks);
    } else {
        // Multi-landmark position detection in sentence order (supports agglutinative Kannada & Hindi suffixes)
        $cleanMsg = mb_strtolower($message, 'UTF-8');
        $foundLandmarks = [];
        foreach ($landmarks as $key => $data) {
            foreach ($data['aliases'] as $alias) {
                $pos = mb_stripos($cleanMsg, mb_strtolower($alias, 'UTF-8'));
                if ($pos !== false) {
                    $foundLandmarks[] = [
                        'pos'  => $pos,
                        'key'  => $key,
                        'name' => $data['name'],
                        'lat'  => $data['lat'],
                        'lng'  => $data['lng']
                    ];
                    break;
                }
            }
        }
        if (count($foundLandmarks) >= 2) {
            usort($foundLandmarks, fn($a, $b) => $a['pos'] <=> $b['pos']);
            $extractedPickup = $foundLandmarks[0];
            $extractedDrop   = $foundLandmarks[1];
        } elseif (count($foundLandmarks) === 1) {
            $single = $foundLandmarks[0];
            if (empty($state['pickup'])) {
                $extractedPickup = $single;
            } elseif (empty($state['destination'])) {
                $extractedDrop = $single;
            }
        }
    }

    // Current location mention
    if (preg_match('/(current location|here|my location|ನನ್ನ ಸ್ಥಳ|ಪ್ರಸ್ತುತ ಸ್ಥಳ|मेरा स्थान|यहाँ)/ui', $lowerMsg)) {
        $extractedPickup = [
            'name' => 'Current Location',
            'lat'  => 12.3051,
            'lng'  => 76.6551,
            'is_gps' => true
        ];
    }

    // Update state slots
    if ($extractedPickup) $state['pickup'] = $extractedPickup;
    if ($extractedDrop)   $state['destination'] = $extractedDrop;
    if ($extractedVType)  $state['vehicle_type'] = $extractedVType;
    if ($extractedPay)    $state['payment_method'] = $extractedPay;

    // Check if user confirmed booking
    if (($state['step'] ?? '') === 'await_confirm') {
        if (preg_match('/(yes|confirm|book|ok|y|ಹೌದು|ಖಚಿತ|ಬುಕ್|ಬುಕ್ ಮಾಡಿ|ಸರಿ|हाँ|पक्का|बुक करें|करो)/ui', $lowerMsg)) {
            // Trigger ride request action
            $actions = [
                [
                    'type'    => 'request_ride',
                    'payload' => [
                        'pickup_lat'     => $state['pickup']['lat'],
                        'pickup_lng'     => $state['pickup']['lng'],
                        'pickup_text'    => $state['pickup']['name'],
                        'drop_lat'       => $state['destination']['lat'],
                        'drop_lng'       => $state['destination']['lng'],
                        'drop_text'      => $state['destination']['name'],
                        'vehicle_type'   => $state['vehicle_type'] ?? 'cab',
                        'payment_method' => $state['payment_method'] ?? 'Cash',
                        'payment_status' => $state['payment_status'] ?? 'pending',
                        'payment_ref'    => $state['payment_ref'] ?? null,
                        'is_pooled'      => !empty($state['is_pooled']),
                        'women_only'     => !empty($state['women_only']),
                        'safety_mode'    => !empty($state['safety_mode'])
                    ]
                ]
            ];

            $reply = match($lang) {
                'kn' => "ಧನ್ಯವಾದಗಳು! ನಿಮ್ಮ " . strtoupper($state['vehicle_type'] ?? 'CAB') . " ಸವಾರಿ ಕಾಯ್ದಿರಿಸಲಾಗುತ್ತಿದೆ. ಚಾಲಕರನ್ನು ಹೊಂದಿಸಲಾಗುತ್ತಿದೆ...",
                'hi' => "धन्यवाद! आपकी " . strtoupper($state['vehicle_type'] ?? 'CAB') . " सवारी बुक की जा रही है। निकटतम ड्राइवर खोजा जा रहा है...",
                default => "Thank you! Booking your " . strtoupper($state['vehicle_type'] ?? 'CAB') . " ride now. Finding the best driver for you..."
            };

            json_response([
                'reply'      => $reply,
                'speak_text' => $reply,
                'actions'    => $actions,
                'state'      => ['step' => 'booking_in_progress']
            ]);
            exit;
        } elseif (preg_match('/(no|cancel|change|ಬೇಡ|ರದ್ದು|बदलो|नहीं)/ui', $lowerMsg)) {
            $state['step'] = 'idle';
            json_response([
                'reply'         => "Booking cancelled. What would you like to change?",
                'speak_text'    => "Booking cancelled.",
                'quick_replies' => ['Change Vehicle', 'Change Destination', 'Clear Chat'],
                'state'         => $state
            ]);
            exit;
        }
    }

    // Step A: Need Pickup?
    if (empty($state['pickup'])) {
        $state['step'] = 'await_pickup';
        $reply = match($lang) {
            'kn' => "ಸವಾರಿ ಬುಕ್ ಮಾಡಲು ಸಂತೋಷ! ನಿಮ್ಮನ್ನು ಎಲ್ಲಿಂದ ಪಿಕಪ್ ಮಾಡಬೇಕು? ('ನನ್ನ ಸ್ಥಳ' ಅಥವಾ ವಿಳಾಸ ನಮೂದಿಸಿ)",
            'hi' => "सवारी बुक करने में मदद करने में खुशी होगी! आपको कहाँ से पिकअप करें? ('मेरा स्थान' या कोई जगह बताएं)",
            default => "Happy to help you book a ride! Where should I pick you up from? (You can say 'My Location' or type any Mysuru landmark)"
        };
        json_response([
            'reply'         => $reply,
            'speak_text'    => $reply,
            'quick_replies' => ['My Location', 'Mysore Palace', 'Railway Station', 'KSRTC Bus Stand'],
            'state'         => $state
        ]);
        exit;
    }

    // Step B: Need Destination?
    if (empty($state['destination'])) {
        $state['step'] = 'await_dest';
        $actions = [['type' => 'set_pickup', 'payload' => $state['pickup']]];
        $reply = match($lang) {
            'kn' => "ಪಿಕಪ್ ಸ್ಥಳ: {$state['pickup']['name']}. ನೀವು ಎಲ್ಲಿಗೆ ಹೋಗಬೇಕು? (ಗಮ್ಯಸ್ಥಾನ)",
            'hi' => "पिकअप स्थान: {$state['pickup']['name']}। आप कहाँ जाना चाहते हैं? (गंतव्य)",
            default => "Pickup set to {$state['pickup']['name']}. Where would you like to go?"
        };
        json_response([
            'reply'         => $reply,
            'speak_text'    => $reply,
            'quick_replies' => ['Mysore Zoo', 'Chamundi Hill', 'Infosys Hebbal', 'Apollo Hospital'],
            'actions'       => $actions,
            'state'         => $state
        ]);
        exit;
    }

    // Both Pickup and Destination are set!
    // Compute distance and multi-tier fares for all 4 types
    $pLat = (float) $state['pickup']['lat'];
    $pLng = (float) $state['pickup']['lng'];
    $dLat = (float) $state['destination']['lat'];
    $dLng = (float) $state['destination']['lng'];

    $distKm = haversine_distance($pLat, $pLng, $dLat, $dLng);
    $tripMin = estimate_trip_eta_minutes($distKm);

    $zone = find_zone_by_coordinates($pdo, $pLat, $pLng);
    $zoneId = $zone ? (int) $zone['id'] : null;
    $surgeDetails = $zoneId ? get_zone_surge_details($pdo, $zoneId) : ['surge_multiplier' => 1.00, 'surge_reason' => 'Normal'];
    $surgeMult = $surgeDetails['surge_multiplier'] ?? 1.00;

    $rates = get_fare_rates($pdo);
    $allTypes = ['bike', 'auto', 'cab', 'suv'];
    $fareCards = [];

    foreach ($allTypes as $vt) {
        $b = calculate_fare_breakdown($distKm, $tripMin, $surgeMult, false, $vt, $rates);
        // Count available nearby drivers
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM drivers WHERE status = 'available' AND COALESCE(vehicle_type, 'cab') = :vt");
        $cntStmt->execute([':vt' => $vt]);
        $avail = (int) $cntStmt->fetchColumn();

        $fareCards[$vt] = [
            'type'        => $vt,
            'label'       => ucfirst($vt),
            'fare'        => $b['final_fare'],
            'subtotal'    => $b['subtotal'],
            'drivers'     => $avail,
            'eta_min'     => max(2, min(8, round($distKm * 0.8) + 2))
        ];
    }

    $state['fare_cards'] = $fareCards;
    $state['distance_km'] = $distKm;
    $state['trip_eta_min'] = $tripMin;
    $state['surge_multiplier'] = $surgeMult;

    // Actions to sync with booking page DOM
    $actions = [
        ['type' => 'set_pickup', 'payload' => $state['pickup']],
        ['type' => 'set_destination', 'payload' => $state['destination']]
    ];

    // Step C: Need Vehicle?
    if (empty($state['vehicle_type'])) {
        $state['step'] = 'await_vehicle';
        $surgeNotice = ($surgeMult > 1.0) ? " (Note: {$surgeMult}x surge active due to high demand)" : "";
        $reply = match($lang) {
            'kn' => "ಪಿಕಪ್: {$state['pickup']['name']}\nಗಮ್ಯಸ್ಥಾನ: {$state['destination']['name']} ({$distKm} km)\nದರಗಳು{$surgeNotice}:\n• ಆಟೋ: ₹{$fareCards['auto']['fare']}\n• ಕ್ಯಾಬ್: ₹{$fareCards['cab']['fare']}\n• ಬೈಕ್: ₹{$fareCards['bike']['fare']}\n• ಎಸ್‌ಯುವಿ: ₹{$fareCards['suv']['fare']}\nಯಾವ ವಾಹನ ಬೇಕು?",
            'hi' => "पिकअप: {$state['pickup']['name']}\nगंतव्य: {$state['destination']['name']} ({$distKm} km)\nकिराया{$surgeNotice}:\n• ऑटो: ₹{$fareCards['auto']['fare']}\n• कैब: ₹{$fareCards['cab']['fare']}\n• बाइक: ₹{$fareCards['bike']['fare']}\n• एसयूवी: ₹{$fareCards['suv']['fare']}\nकौन सा वाहन चुनना चाहते हैं?",
            default => "Route: {$state['pickup']['name']} → {$state['destination']['name']} ({$distKm} km, ~{$tripMin} mins){$surgeNotice}.\n\nChoose your vehicle:\n• Auto: ₹{$fareCards['auto']['fare']} (~{$fareCards['auto']['eta_min']}m pickup)\n• Cab: ₹{$fareCards['cab']['fare']} (~{$fareCards['cab']['eta_min']}m pickup)\n• Bike: ₹{$fareCards['bike']['fare']} (~{$fareCards['bike']['eta_min']}m pickup)\n• Prime SUV: ₹{$fareCards['suv']['fare']} (~{$fareCards['suv']['eta_min']}m pickup)"
        };

        json_response([
            'reply'         => $reply,
            'speak_text'    => "Fares calculated for {$distKm} km. Auto is rupees {$fareCards['auto']['fare']}, Cab is rupees {$fareCards['cab']['fare']}. Which vehicle do you prefer?",
            'quick_replies' => ['Auto', 'Cab', 'Bike', 'Prime SUV'],
            'actions'       => array_merge($actions, [['type' => 'fare_cards', 'payload' => $fareCards]]),
            'state'         => $state
        ]);
        exit;
    }

    $chosenVType = $state['vehicle_type'];
    $chosenFare = $fareCards[$chosenVType]['fare'] ?? 85.00;
    $actions[] = ['type' => 'set_vehicle', 'payload' => ['vehicle_type' => $chosenVType]];

    // Step D: Need Payment?
    if (empty($state['payment_method'])) {
        $state['step'] = 'await_payment';
        $reply = match($lang) {
            'kn' => "ದರ: ₹{$chosenFare} (" . ucfirst($chosenVType) . "). ನೀವು ಹೇಗೆ ಪಾವತಿಸಲು ಬಯಸುತ್ತೀರಿ? ನಗದು (Cash) ಅಥವಾ ಯುಪಿಐ (UPI Online)?",
            'hi' => "किराया: ₹{$chosenFare} (" . ucfirst($chosenVType) . ")। आप कैसे भुगतान करना चाहेंगे? नकद (Cash) या यूपीआई (UPI)?",
            default => "The fare for " . ucfirst($chosenVType) . " is ₹{$chosenFare}. How would you like to pay? Cash or UPI?"
        };
        json_response([
            'reply'         => $reply,
            'speak_text'    => "Fare is rupees {$chosenFare}. Pay with cash or UPI?",
            'quick_replies' => ['Cash', 'UPI (Google Pay / PhonePe / Paytm)'],
            'actions'       => $actions,
            'state'         => $state
        ]);
        exit;
    }

    // If Payment is UPI and not yet paid, open simulated UPI payment card
    if ($state['payment_method'] === 'UPI' && ($state['payment_status'] ?? '') !== 'paid') {
        $state['step'] = 'await_upi_sheet';
        $reply = match($lang) {
            'kn' => "₹{$chosenFare} ಪಾವತಿಸಲು ಕೆಳಗಿನ ಯುಪಿಐ (UPI) ಶೀಟ್ ಬಳಸಿ (GPay, PhonePe, Paytm). ಇದು ಸಿಮ್ಯುಲೇಟೆಡ್ ಡೆಮೊ ಪಾವತಿಯಾಗಿದೆ.",
            'hi' => "₹{$chosenFare} का भुगतान करने के लिए नीचे दी गई यूपीआई (UPI) शीट का उपयोग करें। यह सिम्युलेटेड डेमो भुगतान है।",
            default => "Please complete the simulated UPI payment of ₹{$chosenFare} using the payment card below (GPay, PhonePe, Paytm). Note: Simulated payment, no real money moves."
        };
        json_response([
            'reply'      => $reply,
            'speak_text' => "Please authorize the simulated UPI payment of rupees {$chosenFare}.",
            'actions'    => array_merge($actions, [
                [
                    'type'    => 'show_upi_sheet',
                    'payload' => [
                        'amount'       => $chosenFare,
                        'vehicle_type' => $chosenVType,
                        'recipient'    => 'RideMatch Mysuru Transit'
                    ]
                ]
            ]),
            'state'      => $state
        ]);
        exit;
    }

    // Step E: All slots ready! Read back summary and wait for explicit confirmation
    $state['step'] = 'await_confirm';
    $surgeTag = ($surgeMult > 1.0) ? " (includes {$surgeMult}x surge)" : "";
    $payNote  = ($state['payment_method'] === 'UPI') ? "Paid via UPI (Ref: " . ($state['payment_ref'] ?? 'UPI-MYSR-SIM') . ")" : "Cash (pay driver ₹{$chosenFare} at drop-off)";

    $reply = match($lang) {
        'kn' => "ಸವಾರಿ ವಿವರಗಳ ಸಾರಾಂಶ:\n• ಪಿಕಪ್: {$state['pickup']['name']}\n• ಗಮ್ಯಸ್ಥಾನ: {$state['destination']['name']}\n• ವಾಹನ: " . strtoupper($chosenVType) . "\n• ದರ: ₹{$chosenFare}{$surgeTag}\n• ಪಾವತಿ: {$payNote}\n\nಈ ಸವಾರಿಯನ್ನು ಈಗಲೇ ಖಚಿತಪಡಿಸಿ ಬುಕ್ ಮಾಡಲೇ? (ಹೌದು / ಇಲ್ಲ)",
        'hi' => "सवारी का सारांश:\n• पिकअप: {$state['pickup']['name']}\n• गंतव्य: {$state['destination']['name']}\n• वाहन: " . strtoupper($chosenVType) . "\n• किराया: ₹{$chosenFare}{$surgeTag}\n• भुगतान: {$payNote}\n\nक्या आप यह सवारी बुक करना चाहते हैं? (हाँ / नहीं)",
        default => "Here is your trip summary:\n• Pickup: {$state['pickup']['name']}\n• Destination: {$state['destination']['name']}\n• Vehicle: " . strtoupper($chosenVType) . " ({$distKm} km, ~{$tripMin} mins)\n• Total Fare: ₹{$chosenFare}{$surgeTag}\n• Payment: {$payNote}\n\nWould you like me to confirm and book this ride now?"
    };

    $speak = "Trip from {$state['pickup']['name']} to {$state['destination']['name']} by {$chosenVType} for rupees {$chosenFare}. Say Yes to book now.";

    json_response([
        'reply'         => $reply,
        'speak_text'    => $speak,
        'quick_replies' => ['Yes, Book Ride Now', 'Change Vehicle', 'Cancel'],
        'actions'       => $actions,
        'state'         => $state
    ]);

} catch (Throwable $e) {
    error_log("RideMatch Chatbot Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    json_response([
        'reply'         => "I encountered a hiccup processing your request. Please tap below to retry or choose an option.",
        'speak_text'    => "Sorry, I had trouble connecting. Please tap retry.",
        'quick_replies' => ['Retry', 'Book a Cab', 'Where is my driver?', 'Help'],
        'actions'       => [['type' => 'error', 'payload' => ['error' => $e->getMessage()]]],
        'state'         => ['step' => 'idle']
    ]);
}
