<?php // DARK AESTHETIC CLIENT LOGIN PAGE ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Device Login • La Rose Noire</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="styles/login_styles.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#F8C8DC', // Pink override for client theme
                        'primary-dark': '#EDA6C4',
                        'primary-light': '#FCE5F0',
                        secondary: '#06b6d4',
                        accent: '#ff80bf', // Pinker accent
                        success: '#10b981',
                        warning: '#f59e0b',
                        danger: '#ef4444',
                        dark: {
                            900: '#0a0a0f',
                            800: '#0f0f1a',
                            700: '#1a1a2e',
                            600: '#252538',
                        }
                    },
                    animation: {
                        'float': 'float 6s ease-in-out infinite',
                        'pulse-glow': 'icon-pulse 3s ease-in-out infinite',
                        'bounce-in': 'bounce-in 0.8s cubic-bezier(0.68, -0.55, 0.265, 1.55)',
                        'slide-up': 'slide-up 0.6s ease-out',
                        'fade-in': 'fade-in 0.5s ease-out'
                    }
                }
            }
        }
    </script>
</head>

<body class="min-h-screen flex items-center justify-center p-4 relative overflow-hidden bg-black text-white">

    <!-- Animated Background Grid -->
    <div class="fixed inset-0 bg-[url('images/grid.png')] opacity-20 pointer-events-none"></div>

    <!-- Floating Orbs -->
    <div class="fixed inset-0 -z-10 overflow-hidden">
        <div class="orb orb-1 bg-pink-500/20 blur-3xl w-96 h-96 absolute top-0 left-0 animate-float"></div>
        <div class="orb orb-2 bg-purple-500/20 blur-3xl w-96 h-96 absolute bottom-0 right-0 animate-float" style="animation-delay: 2s"></div>
    </div>

    <!-- Main Login Container -->
    <div
        class="login-container w-full max-w-md bg-[#111]/80 backdrop-blur-xl rounded-3xl overflow-hidden flex flex-col shadow-2xl relative z-10 border border-white/10">

        <!-- Header -->
        <div class="p-8 pb-0 text-center">
             <div class="w-20 h-20 bg-gradient-to-br from-pink-400 to-purple-600 rounded-2xl mx-auto flex items-center justify-center shadow-lg shadow-pink-500/20 mb-6">
                <i class="fas fa-headphones text-3xl text-white"></i>
             </div>
             <h1 class="text-3xl font-bold bg-gradient-to-r from-pink-200 to-pink-400 bg-clip-text text-transparent mb-2">Device Access</h1>
             <p class="text-gray-400 text-sm">Please authenticate to connect this device</p>
        </div>

        <!-- Login Form -->
        <div class="p-8 pt-6">
            <form action="/auth/authenticate_client.php" method="POST" class="space-y-6">
                <!-- Username Field -->
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider ml-1">
                        Biometrics ID / Username
                    </label>
                    <div class="relative group">
                        <input type="text" name="username" required
                            class="w-full bg-[#0a0a0a] border border-[#333] rounded-xl px-4 py-3 pl-10 text-white focus:outline-none focus:border-pink-400 focus:ring-1 focus:ring-pink-400 transition"
                            placeholder="Enter Username">
                        <i class="fas fa-user absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-600 group-focus-within:text-pink-400 transition"></i>
                    </div>
                </div>

                <!-- Password Field -->
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider ml-1">
                        Password
                    </label>
                    <div class="relative group">
                        <input type="password" name="password" required id="password"
                            class="w-full bg-[#0a0a0a] border border-[#333] rounded-xl px-4 py-3 pl-10 text-white focus:outline-none focus:border-pink-400 focus:ring-1 focus:ring-pink-400 transition"
                            placeholder="Password">
                        <i class="fas fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-600 group-focus-within:text-pink-400 transition"></i>
                    </div>
                </div>

                <!-- Error Messages -->
                <?php if (isset($_GET['error'])): ?>
                    <div class="bg-red-500/10 border border-red-500/50 rounded-lg p-3 flex items-center gap-3 text-red-200 text-sm">
                        <i class="fas fa-exclamation-circle text-red-400"></i>
                        <span>
                            <?php 
                                if($_GET['error'] == 'invalid') echo "Invalid credentials.";
                                elseif($_GET['error'] == 'unauthorized') echo "Account not authorized for Device Login.";
                                else echo "Authentication failed.";
                            ?>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Submit Button -->
                <button type="submit"
                    class="w-full bg-gradient-to-r from-pink-500 to-purple-600 text-white font-bold py-3.5 rounded-xl hover:shadow-lg hover:shadow-pink-500/25 hover:scale-[1.02] active:scale-[0.98] transition-all duration-300">
                    Connect Device
                </button>

            </form>
        </div>
    </div>

</body>
</html>
