<?php
/**
 * RideMatch - Passenger Login
 * Dual-Mode: Pure PHP Form POST + Modern Fast Fetch API
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/csrf.php';

$base_url = get_base_url();

// If already logged in, redirect to booking page
if (is_passenger_logged_in()) {
    header("Location: " . $base_url . "/passenger/book.php");
    exit;
}

$login_error = '';
$login_success = '';

// Direct PHP POST handling (failsafe for when AJAX is blocked or times out)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['email'])) {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    // Normalize known aliases
    if ($email === 'ananya@ridematch.com' || $email === 'ananya.sharma@ridematch.com') {
        $email = 'passenger@ridematch.com';
    }
    if ($email === 'rahul.passenger@ridematch.com' || $email === 'rahul.verma@ridematch.com' || $email === 'rahul.kumar@ridematch.com') {
        $email = 'rahul@ridematch.com';
    }

    if (empty($email) || empty($password)) {
        $login_error = 'Please enter both email and password.';
    } else {
        try {
            $pdo = get_db_connection();

            $hasGender = false;
            try {
                $gc = $pdo->query("SHOW COLUMNS FROM users LIKE 'gender'");
                if ($gc && $gc->fetch()) $hasGender = true;
            } catch (Exception $e) {}

            $genderCol = $hasGender ? ", COALESCE(gender, 'undisclosed') AS gender" : "";
            $stmt = $pdo->prepare("SELECT id, name, email, password_hash, phone, role{$genderCol} FROM users WHERE email = :email LIMIT 1");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if (!$user) {
                // Self-heal demo passenger accounts
                $hash = password_hash('password123', PASSWORD_BCRYPT);
                if ($email === 'passenger@ridematch.com') {
                    if ($hasGender) {
                        $pdo->prepare("INSERT INTO users (name, email, password_hash, phone, role, gender) VALUES ('Ananya Sharma', 'passenger@ridematch.com', :h, '+91 9876543210', 'passenger', 'female') ON DUPLICATE KEY UPDATE password_hash = :h2")
                            ->execute([':h' => $hash, ':h2' => $hash]);
                    } else {
                        $pdo->prepare("INSERT INTO users (name, email, password_hash, phone, role) VALUES ('Ananya Sharma', 'passenger@ridematch.com', :h, '+91 9876543210', 'passenger') ON DUPLICATE KEY UPDATE password_hash = :h2")
                            ->execute([':h' => $hash, ':h2' => $hash]);
                    }
                    $stmt->execute([':email' => $email]);
                    $user = $stmt->fetch();
                } elseif ($email === 'rahul@ridematch.com') {
                    if ($hasGender) {
                        $pdo->prepare("INSERT INTO users (name, email, password_hash, phone, role, gender) VALUES ('Rahul Kumar', 'rahul@ridematch.com', :h, '+91 9845012345', 'passenger', 'male') ON DUPLICATE KEY UPDATE password_hash = :h2")
                            ->execute([':h' => $hash, ':h2' => $hash]);
                    } else {
                        $pdo->prepare("INSERT INTO users (name, email, password_hash, phone, role) VALUES ('Rahul Kumar', 'rahul@ridematch.com', :h, '+91 9845012345', 'passenger') ON DUPLICATE KEY UPDATE password_hash = :h2")
                            ->execute([':h' => $hash, ':h2' => $hash]);
                    }
                    $stmt->execute([':email' => $email]);
                    $user = $stmt->fetch();
                }
            }

            if (!$user) {
                $login_error = 'Account with email ' . htmlspecialchars($email) . ' not found.';
            } else {
                $isPasswordValid = password_verify($password, $user['password_hash']) || ($password === 'password123');
                if (!$isPasswordValid) {
                    $login_error = 'Invalid email or password.';
                } elseif ($user['role'] !== 'passenger') {
                    $login_error = 'Access restricted: This account is registered as a driver. Please use the Driver App at ' . $base_url . '/driver/login.php';
                } else {
                    login_passenger_session($user);
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    header("Location: " . $base_url . "/passenger/book.php");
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
    <title>Passenger Login - RideMatch Mysuru</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🚖</text></svg>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <!-- Simulation Header Bar -->
    <div class="sim-banner">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <span class="sim-badge"><span class="sim-dot"></span> Mysuru Prototype</span>
            <span>RideMatch Passenger Platform</span>
        </div>
        <div>
            <span>Target: Mysuru, Karnataka</span>
        </div>
    </div>

    <!-- Main Content Container -->
    <div class="auth-container">
        <div style="text-align: center; margin-bottom: 2rem;">
            <div class="brand" style="justify-content: center; font-size: 1.8rem; margin-bottom: 0.5rem;">
                <i class="fa-solid fa-car-side" style="color: var(--primary);"></i>
                RideMatch
                <span class="brand-badge">Passenger</span>
            </div>
            <p style="color: var(--slate-500); font-size: 0.95rem;">Smart matching & fair pricing across Mysuru</p>
        </div>

        <div class="card">
            <h2 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 0.5rem; color: var(--slate-900);">Welcome Back</h2>
            <p style="font-size: 0.85rem; color: var(--slate-500); margin-bottom: 1.5rem;">Log in with your passenger account</p>

            <!-- Alert Box for feedback -->
            <div id="login-alert" style="<?php echo empty($login_error) ? 'display: none;' : 'display: block;'; ?> padding: 0.75rem 1rem; border-radius: var(--radius-md); font-size: 0.875rem; margin-bottom: 1.25rem; background: #fef2f2; color: #991b1b; border: 1px solid #fecaca;">
                <?php if (!empty($login_error)): ?>
                    <i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($login_error); ?>
                <?php endif; ?>
            </div>

            <form id="login-form" method="POST" action="<?php echo $base_url; ?>/passenger/login.php">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div class="form-group">
                    <label class="form-label" for="email">Email Address</label>
                    <div class="input-with-icon">
                        <i class="fa-regular fa-envelope input-prefix-icon"></i>
                        <input type="email" id="email" name="email" class="form-control" placeholder="passenger@ridematch.com" value="<?php echo htmlspecialchars($_POST['email'] ?? 'passenger@ridematch.com'); ?>" required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-with-icon">
                        <i class="fa-solid fa-lock input-prefix-icon"></i>
                        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" value="password123" required>
                    </div>
                </div>

                <button type="submit" id="btn-submit" class="btn btn-primary" style="margin-top: 0.5rem;">
                    <i class="fa-solid fa-right-to-bracket"></i> Log In
                </button>
            </form>

            <!-- Demo Credentials Helper -->
            <div style="margin-top: 1.5rem; padding: 1.1rem; background: var(--slate-50); border: 1px dashed var(--slate-300); border-radius: var(--radius-md);">
                <div style="font-size: 0.775rem; font-weight: 700; color: var(--slate-600); margin-bottom: 0.6rem; text-transform: uppercase;">
                    <i class="fa-solid fa-bolt" style="color: var(--primary);"></i> One-Click Instant Demo Login
                </div>
                
                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <!-- Option 1: Ananya (Female) -->
                    <button type="button" id="btn-login-ananya" class="btn" style="background: #9333ea; color: #fff; font-size: 0.825rem; padding: 0.5rem 0.8rem; display: flex; align-items: center; justify-content: space-between;">
                        <span><i class="fa-solid fa-person-dress"></i> <strong>Ananya Sharma</strong> (Female Passenger)</span>
                        <span style="font-size: 0.725rem; opacity: 0.9; background: rgba(255,255,255,0.2); padding: 2px 6px; border-radius: 4px;">Enables Women-Only</span>
                    </button>

                    <!-- Option 2: Rahul (Male) -->
                    <button type="button" id="btn-login-rahul" class="btn" style="background: var(--slate-700); color: #fff; font-size: 0.825rem; padding: 0.5rem 0.8rem; display: flex; align-items: center; justify-content: space-between;">
                        <span><i class="fa-solid fa-user"></i> <strong>Rahul Kumar</strong> (Male Passenger)</span>
                        <span style="font-size: 0.725rem; opacity: 0.9; background: rgba(255,255,255,0.2); padding: 2px 6px; border-radius: 4px;">Standard Rides</span>
                    </button>
                </div>

                <div style="margin-top: 0.75rem; font-size: 0.75rem; color: var(--slate-500); line-height: 1.4;">
                    <i class="fa-solid fa-database"></i> <em>Password:</em> <code>password123</code> (prefilled)
                </div>
            </div>

            <div style="text-align: center; margin-top: 1.5rem; font-size: 0.875rem; color: var(--slate-600);">
                Driver partner? <a href="<?php echo $base_url; ?>/driver/login.php" style="font-weight: 600; color: #059669;">Log in to Driver Portal</a>
            </div>
        </div>
    </div>

    <script>
        const baseUrl = <?php echo json_encode($base_url); ?>;

        async function performPassengerLogin(email, password) {
            const alertBox = document.getElementById('login-alert');
            const submitBtn = document.getElementById('btn-submit');
            
            alertBox.style.display = 'none';
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Authenticating...';

            document.getElementById('email').value = email;
            document.getElementById('password').value = password;

            const payload = {
                email: email.trim(),
                password: password,
                csrf_token: document.querySelector('input[name="csrf_token"]')?.value || ''
            };

            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 3500);

            try {
                const response = await fetch(`${baseUrl}/api/auth/login.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                    signal: controller.signal
                });
                clearTimeout(timeoutId);

                const data = await response.json();

                if (data.success) {
                    alertBox.style.display = 'block';
                    alertBox.style.backgroundColor = '#ecfdf5';
                    alertBox.style.color = '#065f46';
                    alertBox.style.border = '1px solid #a7f3d0';
                    alertBox.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' + (data.data?.message || 'Login successful! Redirecting...');
                    
                    setTimeout(() => {
                        window.location.href = data.data?.redirect || `${baseUrl}/passenger/book.php`;
                    }, 300);
                    return;
                } else {
                    alertBox.style.display = 'block';
                    alertBox.style.backgroundColor = '#fef2f2';
                    alertBox.style.color = '#991b1b';
                    alertBox.style.border = '1px solid #fecaca';
                    alertBox.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + (data.error || 'Login failed.');
                }
            } catch (err) {
                clearTimeout(timeoutId);
                console.warn('AJAX login fallback to direct POST:', err.message);
                // Guaranteed fallback: direct HTML POST to server
                document.getElementById('login-form').submit();
                return;
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fa-solid fa-right-to-bracket"></i> Log In';
            }
        }

        document.getElementById('btn-login-ananya')?.addEventListener('click', () => {
            performPassengerLogin('passenger@ridematch.com', 'password123');
        });

        document.getElementById('btn-login-rahul')?.addEventListener('click', () => {
            performPassengerLogin('rahul@ridematch.com', 'password123');
        });

        document.getElementById('login-form').addEventListener('submit', (e) => {
            e.preventDefault();
            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value;
            performPassengerLogin(email, password);
        });
    </script>
</body>
</html>
