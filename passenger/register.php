<?php
/**
 * RideMatch - Passenger Registration
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/csrf.php';

if (is_passenger_logged_in()) {
    header("Location: " . get_base_url() . "/passenger/book.php");
    exit;
}

$csrf_token = get_csrf_token();
$base_url = get_base_url();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Passenger Sign Up - RideMatch Mysuru</title>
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
            <p style="color: var(--slate-500); font-size: 0.95rem;">Create your passenger account in Mysuru</p>
        </div>

        <div class="card">
            <h2 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 0.5rem; color: var(--slate-900);">Get Started</h2>
            <p style="font-size: 0.85rem; color: var(--slate-500); margin-bottom: 1.5rem;">Quick signup to book rides across Mysuru</p>

            <div id="register-alert" style="display: none; padding: 0.75rem 1rem; border-radius: var(--radius-md); font-size: 0.875rem; margin-bottom: 1.25rem;"></div>

            <form id="register-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div class="form-group">
                    <label class="form-label" for="name">Full Name</label>
                    <div class="input-with-icon">
                        <i class="fa-regular fa-user input-prefix-icon"></i>
                        <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Ananya Sharma" required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Email Address</label>
                    <div class="input-with-icon">
                        <i class="fa-regular fa-envelope input-prefix-icon"></i>
                        <input type="email" id="email" name="email" class="form-control" placeholder="ananya@example.com" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number</label>
                    <div class="input-with-icon">
                        <i class="fa-solid fa-phone input-prefix-icon"></i>
                        <input type="tel" id="phone" name="phone" class="form-control" placeholder="+91 9876543210" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="gender">Gender (self-declared, optional)</label>
                    <div class="input-with-icon">
                        <i class="fa-solid fa-venus-mars input-prefix-icon"></i>
                        <select id="gender" name="gender" class="form-control">
                            <option value="undisclosed">Prefer not to say / Leave blank</option>
                            <option value="female">Female</option>
                            <option value="male">Male</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <span style="font-size: 0.75rem; color: var(--slate-500); margin-top: 0.25rem; display: block;">
                        Used only to offer women-only rides. You can leave it blank.
                    </span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password (min 6 characters)</label>
                    <div class="input-with-icon">
                        <i class="fa-solid fa-lock input-prefix-icon"></i>
                        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" minlength="6" required>
                    </div>
                </div>

                <button type="submit" id="btn-submit" class="btn btn-primary" style="margin-top: 0.5rem;">
                    <i class="fa-solid fa-user-plus"></i> Create Passenger Account
                </button>
            </form>

            <div style="text-align: center; margin-top: 1.5rem; font-size: 0.875rem; color: var(--slate-600);">
                Already have an account? <a href="<?php echo $base_url; ?>/passenger/login.php" style="font-weight: 600;">Log in here</a>
            </div>
        </div>
    </div>

    <script>
        const baseUrl = <?php echo json_encode($base_url); ?>;

        document.getElementById('register-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const alertBox = document.getElementById('register-alert');
            const submitBtn = document.getElementById('btn-submit');

            alertBox.style.display = 'none';
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Creating Account...';

            const payload = {
                name: document.getElementById('name').value.trim(),
                email: document.getElementById('email').value.trim(),
                phone: document.getElementById('phone').value.trim(),
                gender: document.getElementById('gender').value,
                password: document.getElementById('password').value,
                csrf_token: document.querySelector('input[name="csrf_token"]').value
            };

            try {
                const response = await fetch(`${baseUrl}/api/auth/register.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await response.json();

                if (data.success) {
                    alertBox.style.display = 'block';
                    alertBox.style.backgroundColor = '#ecfdf5';
                    alertBox.style.color = '#065f46';
                    alertBox.style.border = '1px solid #a7f3d0';
                    alertBox.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' + data.data.message;
                    
                    setTimeout(() => {
                        window.location.href = data.data.redirect || `${baseUrl}/passenger/book.php`;
                    }, 500);
                } else {
                    alertBox.style.display = 'block';
                    alertBox.style.backgroundColor = '#fef2f2';
                    alertBox.style.color = '#991b1b';
                    alertBox.style.border = '1px solid #fecaca';
                    alertBox.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + (data.error || 'Registration failed.');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<i class="fa-solid fa-user-plus"></i> Create Passenger Account';
                }
            } catch (err) {
                alertBox.style.display = 'block';
                alertBox.style.backgroundColor = '#fef2f2';
                alertBox.style.color = '#991b1b';
                alertBox.style.border = '1px solid #fecaca';
                alertBox.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> Network error: ' + err.message;
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fa-solid fa-user-plus"></i> Create Passenger Account';
            }
        });
    </script>
</body>
</html>
