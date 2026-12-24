# RideMatch - Algorithmic Fairness & Intelligent Dispatch Platform

**RideMatch** is a production-grade passenger ride-hailing prototype built with **PHP 8 (frameworkless)**, **PDO + MySQL**, **Vanilla JavaScript**, **Leaflet.js** on OpenStreetMap, and **OSRM Road Routing**. Centered on **Mysuru, Karnataka**, it demonstrates balanced multi-criteria driver matching (MCDA), dynamic spatial surge pricing, multi-tier vehicle selection, emergency hospital dispatch, algorithmic fairness metrics, and multilingual voice announcements.

---

## 📌 Problem Statement

Traditional ride-hailing algorithms greedily dispatch the nearest driver. In real cities like Mysuru, this creates four fundamental systemic failures:
1. **Driver Burnout & Earnings Inequality**: Central drivers near high-demand tourist zones (e.g. Mysore Palace, Railway Station) receive back-to-back rides while drivers in outer suburbs (Hebbal, Chamundi Hill) experience long, uncompensated idle times.
2. **High Rejection & Cancellation Rates**: Overworked drivers frequently reject short trips or trips away from hubs, causing passenger re-requests and wasted time.
3. **Surge Inflation**: Supply shortages in outer zones trigger artificial, aggressive surge multipliers (up to 2.5x) for riders.
4. **Emergency Inefficiency**: Conventional apps force passengers in medical emergencies to navigate vehicle tiers, surge checks, and fairness delays rather than instantly securing nearest hospital transport.

**The RideMatch Solution**: RideMatch deploys a 5-factor **Multi-Criteria Decision Analysis (MCDA)** scoring engine that balances passenger proximity with driver workload equity, acceptance reliability, and idle time, coupled with an automated emergency dispatch pipeline.

---

## 🗺️ Feature Mapping Table

| Feature Category | Expected Capability | Page / Frontend | Backend Endpoint / File |
| :--- | :--- | :--- | :--- |
| **Authentication** | Secure passenger registration, login, session checks, CSRF protection | `/passenger/login.php`<br>`/passenger/register.php` | `/api/auth/login.php`<br>`/api/auth/register.php`<br>`/config/auth.php` |
| **Booking & Routing** | OSRM road geometry, 5s timeout, Haversine fallback, draggable pins, location swap | `/passenger/book.php`<br>`/assets/js/book.js` | `https://router.project-osrm.org`<br>`/config/fare.php` |
| **Vehicle Selection** | 4 tiers (Bike, Auto, Cab, SUV) with capacity, ETAs, fares, and surge display | `/passenger/book.php` | `/api/fare/estimate.php`<br>`/config/fare.php` |
| **Algorithmic Dispatch** | 5-factor MCDA allocator (Distance 35%, ETA 25%, Workload 15%, Acceptance 15%, Idle 10%) | `/passenger/ride.php` | `/config/allocator.php`<br>`/api/rides/request.php` |
| **Driver Comparison** | "Nearest Driver vs Our Choice" table & dynamic explanation on live ride | `/passenger/ride.php`<br>`/assets/js/ride.js` | `/api/rides/status.php`<br>`/config/allocator.php` |
| **SOS Emergency System** | Red floating button, 3 emergency types, 5s countdown, live responder telemetry, Web Audio siren, safe places | `/passenger/sos.php`<br>`/assets/js/sos_sheet.js`<br>`/assets/js/sos.js` | `/api/rides/emergency.php`<br>`/api/safe_places/index.php`<br>`/api/emergency_contacts/index.php` |
| **Public Trip Sharing** | Token-based public tracking link, 1-hr expiration, WhatsApp & SMS dispatch, zero PII exposed | `/track.php`<br>`/track.php?token=...` | `/api/rides/track.php` |
| **Women-Only Rides** | Self-declared gender, verified female drivers matching, women-only pooling, driver badge | `/passenger/book.php`<br>`/passenger/register.php` | `/config/allocator.php`<br>`/api/rides/request.php` |
| **Safety Shield** | 4-digit start PIN verification, night & safety check-ins (with auto-SOS), >1km route deviation alerts | `/passenger/ride.php`<br>`/assets/js/ride.js` | `/api/dev/simulate_driver_response.php`<br>`/passenger/ride.php` |
| **AI Ride Assistant** | Multi-lingual voice/text chatbot (EN/KN/HI), SpeechRecognition & Synthesis, Elderly Mode, slot filling, simulated UPI | `/assets/js/chatbot.js`<br>`/api/chatbot.php` | `/api/chatbot.php`<br>Client Web Speech API |
| **Impact Analytics** | Pickup wait baseline, workload spread, reassignment recovery, pooling CO2, SOS count, women-only metrics | `/passenger/impact.php` | `/passenger/impact.php`<br>Chart.js CDN |
| **Demo Mode** | 6-step checklist, simulation speed selector (1x/2x/4x), 1-click demo data reset, instant login buttons | `/passenger/login.php`<br>`/passenger/book.php` | `/api/demo/reset.php`<br>`/api/dev/run_migration.php` |
| **Ride Lifecycle Sim** | Dev simulation bar (Driver Accepts, Arrives, Starts, Completes, Rejection Reassignment) | `/passenger/ride.php` | `/api/dev/simulate_driver_response.php` |
| **Ride History** | Filtered audit log, receipts, distance, fare, and chronological event modal | `/passenger/history.php` | `/api/rides/history.php` |

---

## 🏛️ System Architecture

```
                                  [ PASSENGER CLIENT ]
               (Vanilla JS + Leaflet.js + Chart.js + Speech Synthesis)
                    │                       │                      │
       OSRM Road    │          HTTP Telemetry             HTTP Requests
       Routing API  │          Polling (0.75s-3s)         (POST / JSON)
            │       │                       │                      │
            ▼       ▼                       ▼                      ▼
    ┌────────────────┐             ┌────────────────────────────────┐
    │ OpenStreetMap  │             │     RideMatch REST API         │
    │ Public OSRM    │             │  (/api/rides, /api/fare, etc.) │
    └────────────────┘             └────────────────┬───────────────┘
                                                    │
                                     ┌──────────────┴──────────────┐
                                     ▼                             ▼
                            ┌─────────────────┐           ┌─────────────────┐
                            │ Multi-Criteria  │           │   Fare Engine   │
                            │ Decision Alloc. │           │  & Zone Surge   │
                            │ (/config/alloc) │           │ (/config/fare)  │
                            └────────┬────────┘           └────────┬────────┘
                                     │                             │
                                     └──────────────┬──────────────┘
                                                    ▼
                                       ┌─────────────────────────┐
                                       │     MySQL Database      │
                                       │ (12 Zones, 15 Drivers,  │
                                       │ 6 Hospitals, 40+ Rides) │
                                       └─────────────────────────┘
```

### MCDA Multi-Criteria Allocation Formula
Each available candidate driver $i$ of matching vehicle type is evaluated using Min-Max Normalized criteria:
$$\text{Score}_i = 0.35 \times S_{\text{dist}} + 0.25 \times S_{\text{eta}} + 0.15 \times S_{\text{workload}} + 0.15 \times S_{\text{acceptance}} + 0.10 \times S_{\text{idle}}$$
- $S_{\text{dist}} = 1 - \frac{d_i - d_{\min}}{d_{\max} - d_{\min}}$ (shorter distance scores higher)
- $S_{\text{eta}} = 1 - \frac{\text{ETA}_i - \text{ETA}_{\min}}{\text{ETA}_{\max} - \text{ETA}_{\min}}$ (faster arrival scores higher)
- $S_{\text{workload}} = 1 - \frac{\text{rides}_i - \text{rides}_{\min}}{\text{rides}_{\max} - \text{rides}_{\min}}$ (fewer rides completed today scores higher)
- $S_{\text{acceptance}} = \frac{\text{rate}_i}{100}$ (higher acceptance history scores higher)
- $S_{\text{idle}} = \frac{\text{idle}_i - \text{idle}_{\min}}{\text{idle}_{\max} - \text{idle}_{\min}}$ (longer idle wait time scores higher)

*In SOS Emergency Mode, fairness criteria are bypassed and the closest available Cab or SUV is dispatched immediately strictly by minimum Euclidean distance.*

---

## ⚙️ Setup Steps for XAMPP

### 1. Requirements
- Windows, macOS, or Linux running **XAMPP** (Apache + MySQL).
- PHP 8.0 or higher with `pdo_mysql` extension enabled.

### 2. Project Installation
Place the project into your XAMPP web root directory:
```
C:\xampp\htdocs\jain\
```
*(Or `C:\xampp\htdocs\ridematch\`; the base URL helper auto-detects either folder name).*

### 3. Database Setup & Migration
1. Start **Apache** and **MySQL** in your XAMPP Control Panel.
2. In phpMyAdmin (`http://localhost/phpmyadmin`), ensure database **`ridematch`** exists.
3. Import the primary files if setting up fresh:
   - `sql/schema.sql` (Creates primary tables)
   - `sql/seed.sql` (Seeds 15 initial drivers, 12 zones, 40 past rides)
4. **Run Phase 5 Migration (One-Click)**:
   Simply open in your browser:
   ```
   http://localhost/jain/api/dev/run_migration.php
   ```
   *This automatically executes `/sql/migration_phase5.sql` with zero manual SQL editing. It is completely safe to run multiple times (idempotent) and adds all columns for SOS emergency, women-only rides, 6 Mysuru hospitals + 3 police stations, 2 ambulances, 6 verified female drivers, and chat tables.*

### 4. Open in Browser
```
http://localhost/jain/
```
*(Or `http://localhost/jain/passenger/book.php`)*

---

## 🔑 Demo Credentials

| Role | Name & Gender | Email | Password | What to Test |
| :--- | :--- | :--- | :--- | :--- |
| **Demo Female Passenger** | Ananya Sharma (Female) | `passenger@ridematch.com` | `password123` | **Enables Women-Only Rides toggle**, safety check-ins, trip sharing |
| **Demo Male Passenger** | Rahul Kumar (Male) | `rahul.passenger@ridematch.com` | `password123` | Tests standard rides, multi-tier vehicles, pooling |
| **Verified Women Drivers (6)** | Deepa, Priya, Sunita, Kavitha, Lakshmi, Rekha | `deepa@ridematch.com` etc. | `password123` | Exclusively matched for female passengers when Women-Only is active |
| **Simulated Ambulances (2)** | Mysuru Ambulance 1 & 2 | `ambulance1@ridematch.com` | `password123` | Dispatched first during Medical and Accident emergencies (0 fare) |

*The login page includes 1-click instant login buttons for both Ananya (Female) and Rahul (Male) for effortless testing without typing passwords.*

---

## 🛡️ Three Advanced Safety & Intelligence Feature Sets

### 1. SOS Emergency Flow
- **Global Floating SOS Button**: Accessible from any passenger screen with an attention-grabbing pulsing red halo.
- **3-Option Emergency Sheet**: Medical Emergency, I Feel Unsafe, and Accident.
- **5-Second Countdown Guard**: Clear audio beep countdown with an instant "Cancel" button to prevent accidental triggers.
- **Zero-Fare Distance Dispatch**: Bypasses fairness scoring to match the absolute nearest responder (ambulance for medical/accident, nearest cab/SUV for unsafe escort) directly to the nearest hospital or police station.
- **Live Emergency Screen (`/passenger/sos.php?id=`)**: Pulsing red header, 6-step responder progression timeline, responder details, simulated phone call modal, safe place details with directions, and one-tap emergency call buttons for **108**, **112**, and **1091** (Women Helpline).
- **Public Trip Tracking (`/track.php?token=...`)**: Unauthenticated live tracking link for family and emergency contacts. Automatically expires 1 hour after ride ends. Sanitizes all driver and passenger PII (no phone numbers or email addresses exposed).
- **Web Audio Alert Siren**: Generates a distinctive two-tone synthesizer emergency siren via the browser Web Audio API with an instant mute toggle and device vibration.

### 2. Women-Only Rides & Protective Safety Shield
- **Per-Trip Booking Option**: Do not require gender or women-only selections on sign-in, registration, or profile pages. The toggle is placed directly on the booking screen right before vehicle selection: *"For women passengers — matches verified women drivers only at no extra fare"*.
- **Immediate Filtering**: Toggling it on immediately filters vehicle availability and fare estimates to verified female drivers (`women_verified = 1`, `gender = 'female'`). Women-only pools only match female riders.
- **4-Digit Start PIN**: Driver app simulation requires entering the passenger's 4-digit `start_pin` before changing trip status to ongoing. Wrong PIN displays an explicit error.
- **Automatic WhatsApp & SMS Trip Sharing**: 1-click `wa.me` and `sms:` buttons to share live trip tracking links with emergency contacts.
- **Night & Safety Check-ins**: At night (8 PM – 6 AM) or when Safety Mode is engaged, presents an "Are you safe?" check-in modal every 5 minutes (30s in demo mode). Failure to respond within 60s (15s in demo) or clicking "I need help" automatically escalates into the Unsafe SOS flow.
- **Route Deviation Alert**: Monitors vehicle progress; if deviation exceeds 1 km from the scheduled road route, displays a prominent amber warning card with an immediate SOS trigger button.
- **Impact KPI Cards**: Real-time metrics on `/passenger/impact.php` displaying SOS events, simulated responder latency ($\le 2.5\text{s}$), women-only completed trips, and safety shield features engaged.

### 3. Voice & Text Ride Assistant Chatbot
- **Zero Direct SQL Architecture**: Operates exclusively through a strict whitelist of API actions (`set_pickup`, `set_destination`, `set_vehicle`, `set_options`, `estimate_fare`, `request_ride`, `cancel_ride`, `ride_status`, `trigger_sos`).
- **Floating Assistant Pill & Slide-Over Panel**: Clean UI available across all pages with slide-in animation.
- **Speech-to-Text & Spoken Replies**: Integrated Web Speech API (`SpeechRecognition` and `SpeechSynthesis`) supporting **English (en-IN)**, **Kannada (kn-IN)**, and **Hindi (hi-IN)**.
- **Slow, Large-Text Elderly Mode**: 1-click toggle enlarging fonts (18px+) and slowing down speech synthesis rate ($0.8\times$) for seniors and visually impaired passengers.
- **Slot-Filling State Machine**: Intelligently extracts Mysuru landmarks (Palace, Railway Station, Zoo, Chamundi Hill, Apollo Hospital, Infosys, etc.) in multiple languages.
- **Always Confirms Before Booking**: Never books without reading back the complete summary and waiting for an explicit affirmative answer ("Yes" / "ಹೌದು" / "हाँ").
- **Simulated UPI Payment**: Provides a mock UPI QR code payment modal with a "Mark as Paid" action.
- **Automatic Emergency Escalation**: Recognizes distress keywords in all 3 languages (e.g. *help, emergency, accident, ಸಹಾಯ, ತುರ್ತು, मदद, खतरा*) and offers 1-tap SOS activation.
- **Rate Limiting & Privacy**: Capped at 30 messages/minute per user. Keeps only the last 50 messages in the `chat_messages` table and provides an instant "Clear Chat" action.

---

## 🧪 What is Simulated vs Live

| System Component | Live or Simulated | Implementation Details |
| :--- | :--- | :--- |
| **Road Route & Distance** | **LIVE** | Real road geometry and distance queried from public OSRM API with Haversine fallback. |
| **Driver Movement & Map** | **SIMULATED** | Driver locations interpolated in 3-second polling cycles on Leaflet OpenStreetMap. |
| **Emergency Responders** | **SIMULATED** | Responders accept within 2 seconds; ambulances and police escorts are simulated. **In a real emergency, call 112 or 108.** |
| **Voice TTS & STT** | **LIVE** | Powered live in-browser via the native HTML5 Web Speech API (no external cloud audio bills). |
| **Phone Calls & SMS** | **HYBRID** | Generates real `tel:`, `sms:`, and `https://wa.me/` URLs with pre-filled message text; audio call popups are simulated in-app. |
| **UPI Payment Gateway** | **SIMULATED** | Realistic QR scan screen with simulated payment completion callback. |
| **Driver App Actions** | **SIMULATED** | Top dev simulation bar lets evaluators trigger Driver Accepts, Arrives, Starts (with PIN), and Completes. |

---

## 🔒 Privacy & Security Commitments

1. **Per-Trip Booking Privacy**: Women-only ride selection is chosen per trip on the booking screen without requiring gender on sign-in, registration, or profile.
2. **Public Trip Share Data Sanitization**: Public `/track.php` tokens display only the vehicle model, plate, and ETA on a map. Driver phone numbers, passenger phone numbers, passenger emails, and exact home addresses are completely stripped.
3. **Chat History Pruning**: Chat messages are limited to the user's last 50 interactions, with a 1-click "Clear Chat" button to delete records on demand. All chatbot interactions are stored securely and never touch raw shell or unescaped SQL.

---

## 🎬 4-Minute Scripted Demo Walkthrough

Follow this 4-minute script to demonstrate all new capabilities:

### Minute 1: Booking & Real Road Routing
1. Open `http://localhost/jain/passenger/login.php` and click **"Ananya Sharma (Female Passenger)"**.
2. On `/passenger/book.php`, notice the green pickup pin set to **Mysore Palace**. Under Quick Locations, click **Railway Station**.
3. Observe Leaflet draw the solid road route via the **OSRM public API** and display the floating map route card: `"3.2 km, 11 min &bull; Fastest Road Route"`.
4. Drag the green pickup marker; notice the 500ms debounced update recalculating the route and fare.

### Minute 2: Women-Only Ride with 4-Digit PIN Handshake
1. Right before vehicle selection, notice the **"Women-only ride (verified women drivers only)"** switch.
2. Turn the toggle **ON**. Notice the vehicle selector immediately updates driver counts and ETAs for verified women drivers.
3. Click **Request Ride**. You are directed to `/passenger/ride.php`.
4. Inspect the driver card: notice the purple **"Verified Woman Driver"** badge (Deepa / Priya).
5. In the safety card, note the **4-digit Ride PIN** (e.g. `4821`) and click **"Share via WhatsApp"** to preview the public tracking link.
6. In the top Dev Simulation bar, click **"Start Trip"**. Enter an incorrect PIN to see verification block the trip. Enter the correct PIN to start navigation.

### Minute 3: SOS Emergency Flow & Live Tracking
1. Click the floating red **SOS** button on the bottom right.
2. The full-screen emergency sheet appears. Select **Medical Emergency**.
3. Watch the **5-second countdown timer** tick down with audio beeps (or click **"Confirm SOS Now"**).
4. You are immediately taken to `/passenger/sos.php`:
   - Hear the synthesized Web Audio emergency siren.
   - Observe the 6-step emergency stepper: *SOS Received $\to$ Ambulance Dispatched $\to$ On the way $\to$ Hospital Arrival*.
   - View destination: **Apollo BGS Hospital** with distance and contact links.
   - Note emergency contacts notified via WhatsApp/SMS.
   - Click **"I'm Safe, Cancel SOS"** to resolve the emergency.

### Minute 4: Voice & Text Ride Assistant Chatbot (2 Languages)
1. On `/passenger/book.php`, click the floating **"Ride Assistant"** button.
2. The slide-over chat panel opens. Tap the quick chip: **"Book a Cab"**.
3. Assistant asks for destination. Type or speak: `"Mysore Zoo"`.
4. In the top header of the chat panel, switch the language dropdown to **ಕನ್ನಡ (Kannada)** or **हिन्दी (Hindi)**.
5. The assistant summarizes the ride in the selected language:
   - *"📋 ಸವಾರಿ ವಿವರಗಳು: ಪಿಕಪ್: Mysore Palace, ಗಮ್ಯಸ್ಥಾನ: Mysore Zoo, ದರ: ₹85. ಬುಕಿಂಗ್ ಖಚಿತಪಡಿಸುವುದೇ?"*
6. Type or speak **"ಹೌದು"** (or **"हाँ"** / **"Yes"**).
7. Assistant asks payment method: click **"Pay via UPI (Simulated)"**.
8. Inspect the simulated UPI QR Code modal and click **"I Have Paid"**. The assistant books the ride and navigates to the live tracking screen with the allocated driver!
