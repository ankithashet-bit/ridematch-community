<?php
/**
 * RideMatch - Driver Partner Registration
 */

require_once __DIR__ . '/../config/driver_auth.php';
require_once __DIR__ . '/../config/csrf.php';

// If already logged in, redirect to driver index
if (is_driver_logged_in()) {
    header("Location: " . get_base_url() . "/driver/index.php");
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
    <title>Driver Registration - RideMatch Mysuru</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🚖</text></svg>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <!-- Prototype Header Bar -->
    <div class="sim-banner">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <span class="sim-badge" style="background: #10b981;"><span class="sim-dot" style="background: #ffffff;"></span> Driver Portal</span>
            <span>RideMatch Algorithmic Dispatch &bull; Partner Onboarding</span>
        </div>
        <div>
            <span>Mysuru, Karnataka</span>
        </div>
    </div>

    <!-- Main Container -->
    <div class="auth-container" style="max-width: 540px;">
        <div style="text-align: center; margin-bottom: 1.5rem;">
            <div class="brand" style="justify-content: center; font-size: 1.8rem; margin-bottom: 0.5rem;">
                <i class="fa-solid fa-car-side" style="color: var(--primary);"></i>
                RideMatch
                <span class="brand-badge" style="background: #10b981; color: #ffffff;">Driver Partner</span>
            </div>
            <p style="color: var(--slate-500); font-size: 0.95rem;">Join Mysuru's smart, balanced dispatch network</p>
        </div>

        <div class="card">
            <h2 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 0.25rem; color: var(--slate-900);">Driver Partner Onboarding</h2>
            <p style="font-size: 0.85rem; color: var(--slate-500); margin-bottom: 1.25rem;">Enter your personal and vehicle details to get started</p>

            <div id="register-alert" style="display: none; padding: 0.75rem 1rem; border-radius: var(--radius-md); font-size: 0.875rem; margin-bottom: 1.25rem;"></div>

            <form id="driver-register-form">
                <input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <!-- Full Name -->
                <div class="form-group">
                    <label class="form-label" for="name">Full Legal Name</label>
                    <div class="input-with-icon">
                        <i class="fa-regular fa-user input-prefix-icon"></i>
                        <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Anand Gowda" required autofocus minlength="2">
                    </div>
                </div>

                <!-- Two-column: Email & Phone -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem;">
                    <div class="form-group">
                        <label class="form-label" for="email">Email Address</label>
                        <div class="input-with-icon">
                            <i class="fa-regular fa-envelope input-prefix-icon"></i>
                            <input type="email" id="email" name="email" class="form-control" placeholder="anand@example.com" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="phone">Phone Number</label>
                        <div class="input-with-icon">
                            <i class="fa-solid fa-phone input-prefix-icon"></i>
                            <input type="tel" id="phone" name="phone" class="form-control" placeholder="+91 9886000000" required>
                        </div>
                    </div>
                </div>

                <!-- Password -->
                <div class="form-group">
                    <label class="form-label" for="password">Password <span style="font-weight: 400; color: var(--slate-400);">(Min 8 characters)</span></label>
                    <div class="input-with-icon">
                        <i class="fa-solid fa-lock input-prefix-icon"></i>
                        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required minlength="8">
                    </div>
                </div>

                <!-- Vehicle Type Selection -->
                <div class="form-group">
                    <label class="form-label">Vehicle Category</label>
                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.5rem;" id="vtype-selector">
                        <label class="vtype-option" style="cursor: pointer; border: 2px solid var(--slate-200); border-radius: var(--radius-md); padding: 0.6rem 0.3rem; text-align: center; transition: all 0.15s ease;">
                            <input type="radio" name="vehicle_type" value="bike" style="display: none;">
                            <i class="fa-solid fa-motorcycle" style="font-size: 1.25rem; display: block; margin-bottom: 0.25rem; color: #f59e0b;"></i>
                            <span style="font-size: 0.75rem; font-weight: 700; display: block;">Bike</span>
                        </label>
                        <label class="vtype-option" style="cursor: pointer; border: 2px solid var(--slate-200); border-radius: var(--radius-md); padding: 0.6rem 0.3rem; text-align: center; transition: all 0.15s ease;">
                            <input type="radio" name="vehicle_type" value="auto" style="display: none;">
                            <i class="fa-solid fa-taxi" style="font-size: 1.25rem; display: block; margin-bottom: 0.25rem; color: #10b981;"></i>
                            <span style="font-size: 0.75rem; font-weight: 700; display: block;">Auto</span>
                        </label>
                        <label class="vtype-option active" style="cursor: pointer; border: 2px solid #10b981; background: #ecfdf5; border-radius: var(--radius-md); padding: 0.6rem 0.3rem; text-align: center; transition: all 0.15s ease;">
                            <input type="radio" name="vehicle_type" value="cab" checked style="display: none;">
                            <i class="fa-solid fa-car" style="font-size: 1.25rem; display: block; margin-bottom: 0.25rem; color: var(--primary);"></i>
                            <span style="font-size: 0.75rem; font-weight: 700; display: block;">Cab</span>
                        </label>
                        <label class="vtype-option" style="cursor: pointer; border: 2px solid var(--slate-200); border-radius: var(--radius-md); padding: 0.6rem 0.3rem; text-align: center; transition: all 0.15s ease;">
                            <input type="radio" name="vehicle_type" value="suv" style="display: none;">
                            <i class="fa-solid fa-van-shuttle" style="font-size: 1.25rem; display: block; margin-bottom: 0.25rem; color: #8b5cf6;"></i>
                            <span style="font-size: 0.75rem; font-weight: 700; display: block;">SUV</span>
                        </label>
                    </div>
                </div>

                <!-- Two-column: Vehicle Model & Plate -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem;">
                    <div class="form-group">
                        <label class="form-label" for="vehicle_model">Vehicle Model</label>
                        <div class="input-with-icon">
                            <i class="fa-solid fa-car-rear input-prefix-icon"></i>
                            <input type="text" id="vehicle_model" name="vehicle_model" class="form-control" placeholder="e.g. Maruti Dzire" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="plate">Plate Number</label>
                        <div class="input-with-icon">
                            <i class="fa-solid fa-id-card input-prefix-icon"></i>
                            <input type="text" id="plate" name="plate" class="form-control" placeholder="KA-09-MA-1234" style="text-transform: uppercase;" required>
                        </div>
                    </div>
                </div>

                <button type="submit" id="btn-submit" class="btn btn-primary" style="margin-top: 0.75rem; background: #10b981; border-color: #059669;">
                    <i class="fa-solid fa-car"></i> Complete Registration & Go Online
                </button>
            </form>

            <div style="text-align: center; margin-top: 1.5rem; font-size: 0.875rem; color: var(--slate-600);">
                Already registered as a driver? 
                <a href="<?php echo $base_url; ?>/driver/login.php" style="font-weight: 600; color: #10b981;">Log in to Driver Portal</a>
            </div>
        </div>
    </div>

    <script>
        const BASE_URL = <?php echo json_encode($base_url); ?>;

        // Vehicle category selector UI toggle
        const vtypeOptions = document.querySelectorAll('.vtype-option');
        vtypeOptions.forEach(opt => {
            opt.addEventListener('click', () => {
                vtypeOptions.forEach(o => {
                    o.classList.remove('active');
                    o.style.borderColor = 'var(--slate-200)';
                    o.style.background = '#ffffff';
                });
                opt.classList.add('active');
                opt.style.borderColor = '#10b981';
                opt.style.background = '#ecfdf5';
                opt.querySelector('input[type="radio"]').checked = true;
            });
        });

        // Handle AJAX Registration Form
        document.getElementById('driver-register-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const alertBox = document.getElementById('register-alert');
            const btnSubmit = document.getElementById('btn-submit');

            alertBox.style.display = 'none';

            const password = document.getElementById('password').value;
            if (password.length < 8) {
                alertBox.className = '';
                alertBox.style.display = 'block';
                alertBox.style.backgroundColor = '#fef2f2';
                alertBox.style.color = '#991b1b';
                alertBox.style.border = '1px solid #fecaca';
                alertBox.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> Password must be at least 8 characters.';
                return;
            }

            btnSubmit.disabled = true;
            btnSubmit.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Registering Partner...';

            const selectedVType = document.querySelector('input[name="vehicle_type"]:checked').value;

            const payload = {
                name: document.getElementById('name').value.trim(),
                email: document.getElementById('email').value.trim(),
                phone: document.getElementById('phone').value.trim(),
                password: password,
                vehicle_type: selectedVType,
                vehicle_model: document.getElementById('vehicle_model').value.trim(),
                plate: document.getElementById('plate').value.trim().toUpperCase(),
                csrf_token: document.getElementById('csrf_token').value
            };

            try {
                const res = await fetch(`${BASE_URL}/driver/api/register.php`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': payload.csrf_token
                    },
                    body: JSON.stringify(payload)
                });

                const data = await res.json();

                if (data.success) {
                    alertBox.className = '';
                    alertBox.style.display = 'block';
                    alertBox.style.backgroundColor = '#ecfdf5';
                    alertBox.style.color = '#065f46';
                    alertBox.style.border = '1px solid #a7f3d0';
                    alertBox.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' + (data.data.message || 'Registration successful!');
                    
                    setTimeout(() => {
                        window.location.href = data.data.redirect || `${BASE_URL}/driver/index.php`;
                    }, 800);
                } else {
                    alertBox.className = '';
                    alertBox.style.display = 'block';
                    alertBox.style.backgroundColor = '#fef2f2';
                    alertBox.style.color = '#991b1b';
                    alertBox.style.border = '1px solid #fecaca';
                    alertBox.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + (data.error || 'Registration failed.');
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = '<i class="fa-solid fa-car"></i> Complete Registration & Go Online';
                }
            } catch (err) {
                alertBox.className = '';
                alertBox.style.display = 'block';
                alertBox.style.backgroundColor = '#fef2f2';
                alertBox.style.color = '#991b1b';
                alertBox.style.border = '1px solid #fecaca';
                alertBox.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> Network error: ' + err.message;
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = '<i class="fa-solid fa-car"></i> Complete Registration & Go Online';
            }
        });
    </script>
</body>
</html>
