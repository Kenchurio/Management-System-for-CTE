  // Toggle password visibility and icon
        const passwordInput = document.getElementById('password');
        const toggleBtn = document.getElementById('togglePassword');
        const eyeOpen = document.getElementById('eyeOpen');
        const eyeClosed = document.getElementById('eyeClosed');

        toggleBtn.addEventListener('click', function () {
            const isPassword = passwordInput.type === 'password';
              if (isPassword) {
        // Show the password
        passwordInput.type = 'text';
        eyeOpen.style.display = 'inline';
        eyeClosed.style.display = 'none';
    } else {
        // Hide the password
        passwordInput.type = 'password';
        eyeOpen.style.display = 'none';
        eyeClosed.style.display = 'inline';
    }
});
