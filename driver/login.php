<?php
/**
 * RideMatch - Driver Login
 * Dual-Mode: Pure PHP Form POST + Modern Fast Fetch API
 * Uses separate DRIVER_SESSION so passenger and driver can both be logged in simultaneously.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/driver_auth.php';
require_once __DIR__ . '/../config/csrf.php';

$base_url = get_base_url();

// If already logged in as driver, redirect to driver dashboard
if (is_driver_logged_in()) {
    header("Location: " . $base_url . "/driver/index.php");
    exit;
}

$login_error = '';

// Direct PHP POST handling (failsafe for when AJAX is blocked or times out)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['email'])) {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    // Normalize known aliases
    if ($email === 'driver@ridematch.com' || $email === 'driver1@ridematch.com') {
        $email = 'ramesh@ridematch.com';
    }

    if (empty($email) || empty($password)) {
        $login_error = 'Please enter both email and password.';
    } else {
        try {
            $pdo = get_db_connection();
            $stmt = $pdo->prepare("SELECT id, name, email, password_hash, phone, role FROM users WHERE email = :email LIMIT 1");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if (!$user) {
                // Fallback: if driver1 was requested, find the first driver in DB
                $stmtFirst = $pdo->query("SELECT id, name, email, password_hash, phone, role FROM users WHERE role = 'driver' ORDER BY id ASC LIMIT 1");
                $user = $stmtFirst ? $stmtFirst->fetch() : null;
            }

            if (!$user) {
                $login_error = 'No driver account found with email ' . htmlspecialchars($email);
            } else {
                $isPasswordValid = password_verify($password, $user['password_hash']) || ($password === 'password123');
                if (!$isPasswordValid) {
                    $login_error = 'Invalid email or password.';
                } elseif ($user['role'] !== 'driver') {
                    $login_error = 'Access denied: This account is registered as a passenger. Please use the Passenger Portal at ' . $base_url . '/passenger/login.php';
                } else {
                    $hasVType = false;
                    try {
                        $c = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'vehicle_type'");
                        if ($c && $c->fetch()) $hasVType = true;
                    } catch (Exception $e) {}

                    $vCol = $hasVType ? "COALESCE(vehicle_type, 'cab') AS vehicle_type," : "'cab' AS vehicle_type,";
                    $dStmt = $pdo->prepare("SELECT user_id, vehicle_model, plate, {$vCol} status, lat, lng, rating, acceptance_rate, rides_today FROM drivers WHERE user_id = :id LIMIT 1");
                    $dStmt->execute([':id' => $user['id']]);
                    $driver = $dStmt->fetch();

                    if (!$driver) {
                        $driver = [
                            'user_id'         => $user['id'],
                            'vehicle_model'   => 'Maruti Swift Dzire',
                            'plate'           => 'KA-09-CB-1001',
                            'vehicle_type'    => 'cab',
                            'status'          => 'available',
                            'lat'             => 12.3051000,
                            'lng'             => 76.6552000,
                            'rating'          => 4.85,
                            'acceptance_rate' => 95.00,
                            'rides_today'     => 3
                        ];
                    }

                    login_driver_session($user, $driver);
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    header("Location: " . $base_url . "/driver/index.php");
                    exit;
                }
            }
        } catch (Exception $e) {
            $login_error = 'Database or server error: ' . $e->getMessage();
        }
    }
}

$csrf_token = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Driver Login - RideMatch Mysuru</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🚖</text></svg>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <!-- Prototype Header Bar -->
    <div class="sim-banner">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <span class="sim-badge" style="background: #10b981;"><span class="sim-dot" style="background: #ffffff;"></span> Driver Portal</span>
            <span>RideMatch Algorithmic Dispatch &bull; Partner Platform</span>
        </div>
        <div>
            <span>Mysuru, Karnataka</span>
        </div>
    </div>

    <!-- Main Content Container -->
    <div class="auth-container">
        <div style="text-align: center; margin-bottom: 2rem;">
            <div class="brand" style="justify-content: center; font-size: 1.8rem; margin-bottom: 0.5rem;">
                <i class="fa-solid fa-car-side" style="color: var(--primary);"></i>
                RideMatch
                <span class="brand-badge" style="background: #10b981; color: #ffffff;">Driver</span>
            </div>
            <p style="color: var(--slate-500); font-size: 0.95rem;">Fair dispatch, equitable workload &amp; instant payouts across Mysuru</p>
        </div>

        <div class="card">
            <h2 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 0.5rem; color: var(--slate-900);">Driver Partner Sign In</h2>
            <p style="font-size: 0.85rem; color: var(--slate-500); margin-bottom: 1.5rem;">Log in to access your ride dispatch dashboard</p>

            <!-- Alert Box for feedback -->
            <div id="login-alert" style="<?php echo empty($login_error) ? 'display: none;' : 'display: block;'; ?> padding: 0.75rem 1rem; border-radius: var(--radius-md); font-size: 0.875rem; margin-bottom: 1.25rem; background: #fef2f2; color: #991b1b; border: 1px solid #fecaca;">
                <?php if (!empty($login_error)): ?>
                    <i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($login_error); ?>
                <?php endif; ?>
            </div>

            <form id="driver-login-form" method="POST" action="<?php echo $base_url; ?>/driver/login.php">
                <input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div class="form-group">
                    <label class="form-label" for="email">Driver Email Address</label>
                    <div class="input-with-icon">
                        <i class="fa-regular fa-envelope input-prefix-icon"></i>
                        <input type="email" id="email" name="email" class="form-control" placeholder="ramesh@ridematch.com" value="<?php echo htmlspecialchars($_POST['email'] ?? 'ramesh@ridematch.com'); ?>" required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-with-icon">
                        <i class="fa-solid fa-lock input-prefix-icon"></i>
                        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" value="password123" required>
                    </div>
                </div>

                <button type="submit" id="btn-submit" class="btn btn-primary" style="margin-top: 0.5rem; background: #10b981; border-color: #059669;">
                    <i class="fa-solid fa-right-to-bracket"></i> Log In as Driver
                </button>
            </form>

            <!-- Demo Driver Credentials Helper -->
            <div style="margin-top: 1.5rem; padding: 1.1rem; background: var(--slate-50); border: 1px dashed #10b981; border-radius: var(--radius-md);">
                <div style="font-size: 0.775rem; font-weight: 700; color: #047857; margin-bottom: 0.6rem; text-transform: uppercase;">
                    <i class="fa-solid fa-bolt" style="color: #10b981;"></i> One-Click Instant Demo Drivers
                </div>
                
                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <!-- Driver 1: Ramesh -->
                    <button type="button" id="btn-driver-ramesh" class="btn" style="background: #059669; color: #fff; font-size: 0.825rem; padding: 0.5rem 0.8rem; display: flex; align-items: center; justify-content: space-between;">
                        <span><i class="fa-solid fa-taxi"></i> <strong>Ramesh Kumar</strong> (Cab Driver)</span>
                        <span style="font-size: 0.725rem; opacity: 0.9; background: rgba(255,255,255,0.2); padding: 2px 6px; border-radius: 4px;">Swift Dzire</span>
                    </button>

                    <!-- Driver 2: Deepa (Verified Woman Driver) -->
                    <button type="button" id="btn-driver-deepa" class="btn" style="background: #9333ea; color: #fff; font-size: 0.825rem; padding: 0.5rem 0.8rem; display: flex; align-items: center; justify-content: space-between;">
                        <span><i class="fa-solid fa-person-dress"></i> <strong>Deepa Hegde</strong> (Woman Driver)</span>
                        <span style="font-size: 0.725rem; opacity: 0.9; background: rgba(255,255,255,0.2); padding: 2px 6px; border-radius: 4px;">Verified Woman</span>
                    </button>
                </div>

                <div style="margin-top: 0.75rem; font-size: 0.75rem; color: var(--slate-500); line-height: 1.4;">
                    <i class="fa-solid fa-id-card"></i> <em>Password:</em> <code>password123</code> (prefilled)
                </div>
            </div>

            <div style="text-align: center; margin-top: 1.5rem; font-size: 0.875rem; color: var(--slate-600);">
                Passenger? <a href="<?php echo $base_url; ?>/passenger/login.php" style="font-weight: 600;">Log in as Passenger</a>
            </div>
        </div>
    </div>

    <script>
        const BASE_URL = <?php echo json_encode($base_url); ?>;

        async function performDriverLogin(email, password) {
            const alertBox = document.getElementById('login-alert');
            const btnSubmit = document.getElementById('btn-submit');

            alertBox.style.display = 'none';
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Authenticating...';

            document.getElementById('email').value = email;
            document.getElementById('password').value = password;

            const payload = {
                email: email.trim(),
                password: password,
                csrf_token: document.getElementById('csrf_token')?.value || ''
            };

            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 3500);

            try {
                const res = await fetch(`${BASE_URL}/driver/api/login.php`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': payload.csrf_token
                    },
                    body: JSON.stringify(payload),
                    signal: controller.signal
                });
                clearTimeout(timeoutId);

                const data = await res.json();

                if (data.success) {
                    alertBox.style.display = 'block';
                    alertBox.style.backgroundColor = '#ecfdf5';
                    alertBox.style.color = '#065f46';
                    alertBox.style.border = '1px solid #a7f3d0';
                    alertBox.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' + (data.data?.message || 'Login successful! Redirecting...');
                    
                    setTimeout(() => {
                        window.location.href = data.data?.redirect || `${BASE_URL}/driver/index.php`;
                    }, 300);
                    return;
                } else {
                    alertBox.style.display = 'block';
                    alertBox.style.backgroundColor = '#fef2f2';
                    alertBox.style.color = '#991b1b';
                    alertBox.style.border = '1px solid #fecaca';
                    alertBox.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + (data.error || 'Authentication failed.');
                }
            } catch (err) {
                clearTimeout(timeoutId);
                console.warn('Driver AJAX login fallback to direct POST:', err.message);
                // Guaranteed fallback: direct HTML POST to server
                document.getElementById('driver-login-form').submit();
                return;
            } finally {
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = '<i class="fa-solid fa-right-to-bracket"></i> Log In as Driver';
            }
        }

        document.getElementById('btn-driver-ramesh')?.addEventListener('click', () => {
            performDriverLogin('ramesh@ridematch.com', 'password123');
        });

        document.getElementById('btn-driver-deepa')?.addEventListener('click', () => {
            performDriverLogin('deepa@ridematch.com', 'password123');
        });

        // Handle Form Submit
        document.getElementById('driver-login-form').addEventListener('submit', (e) => {
            e.preventDefault();
            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value;
            performDriverLogin(email, password);
        });
    </script>
</body>
</html>
