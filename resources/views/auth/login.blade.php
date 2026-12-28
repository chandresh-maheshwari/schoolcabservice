<!DOCTYPE html>
<html lang="en">

<head>
    @include('common.browser-failures')
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
    <link rel="shortcut icon" type="images/png"
        href="{{ asset('assets/images/fav-icon/Tahukar Magazine logo vv [Recovered].png') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/custom-css/admincss.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/default_css/main.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/cherrypik-custom-css/custom.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/login.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/all.min.css') }}">
    @include('partials.button-styles')
</head>

<body>
    <main id="app" class="py-4">
        <div class="container">
            <form id="loginForm" class="form" action="{{ route('api.login') }}" method="POST">
                <div class="text text-center my-4">
                    <img src="{{ asset('images/for-schools.png') }}" alt="Logo" style="width: 100px; height: 100px;">
                </div>
                <p class="title" style="font-size: 20px;">Welcome back! Sign in to continue.</p>
                <!-- <p class="message">Sign in to access your account.</p> -->
                <input type="hidden" name="_token" value="{{ csrf_token() }}" />
                <input type="hidden" name="source" value="admin" />

                <label>
                    <input id="email" type="email" placeholder="" class="input" name="email" required
                        autocomplete="email" autofocus>
                    <span>Email</span>
                    <div id="emailError" class="text-danger"></div>
                </label>
                <label>
                    <input id="password" type="password" placeholder="" class="input" name="password" required
                        autocomplete="current-password">
                    <span>Password</span>
                    <i id="togglePassword" class="fas fa-eye"
                        style="cursor: pointer; position: absolute; right: 14px; top: 20px;"></i>
                    <div id="passwordError" class="text-danger"></div>
                </label>
                <button type="submit" class="submit app-submit-button">Submit</button>
                <p class="forgot-password" style="text-align: center;">
                    <a href="{{ route('forgot-password', ['source' => 'login']) }}" style="color: #2d336b;">Forgot
                        Password?</a>
                </p>
            </form>
        </div>
    </main>

    <script>
        @if(session('panel_signed_out'))
            localStorage.removeItem('token');
        @endif
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('loginForm').addEventListener('submit', async function(event) {
                event.preventDefault();

                const email = document.getElementById('email').value;
                const password = document.getElementById('password').value;

                document.getElementById('emailError').textContent = '';
                document.getElementById('passwordError').textContent = '';

                try {
                    const response = await fetch('{{ route('api.login') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value
                        },
                        body: JSON.stringify({
                            email,
                            password,
                            source: 'admin'
                        })
                    });

                    const data = await response.json();

                    if (response.ok) {
                        localStorage.setItem('token', data.token);
                        localStorage.setItem('login_success', 'true');
                        window.location.href = '/admin/dashboard';
                    } else {
                        if (data.errors && data.errors.login) {
                            document.getElementById('emailError').textContent = data.errors.login[0];
                        } else if (data.errors && data.errors.email) {
                            document.getElementById('emailError').textContent = data.errors.email[0];
                        }
                        if (data.errors && data.errors.password) {
                            document.getElementById('passwordError').textContent = data.errors.password[
                                0];
                        }
                    }
                } catch (error) {
                    console.error('Error:', error);
                }
            });

            const togglePassword = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('password');

            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                this.classList.toggle('fa-eye-slash');
            });
        });
    </script>
</body>

</html>
