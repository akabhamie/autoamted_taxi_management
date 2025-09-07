<?php
session_start();

// If user is already logged in, redirect to dashboard
if (isset($_SESSION['user_logged_in']) && $_SESSION['user_logged_in'] === true) {
    header('Location: dashboard.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TaxiFlow Uganda - Smart Taxi Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-color: #2c5530;
            --secondary-color: #fcdc00;
            --accent-color: #e74c3c;
            --dark-color: #1a1a1a;
            --light-color: #f8f9fa;
            --success-color: #27ae60;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            line-height: 1.6;
            color: var(--dark-color);
            overflow-x: hidden;
        }

        /* Hero Section */
        .hero-section {
            background: linear-gradient(135deg, var(--primary-color) 0%, #1e3a24 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            position: relative;
            overflow: hidden;
        }

        .hero-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000"><defs><pattern id="taxi-pattern" x="0" y="0" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="50" cy="50" r="2" fill="%23fcdc00" opacity="0.1"/></pattern></defs><rect width="1000" height="1000" fill="url(%23taxi-pattern)"/></svg>') repeat;
            opacity: 0.1;
        }

        .hero-content {
            position: relative;
            z-index: 2;
        }

        .hero-title {
            font-size: 3.5rem;
            font-weight: 700;
            color: white;
            margin-bottom: 1.5rem;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }

        .hero-subtitle {
            font-size: 1.25rem;
            color: rgba(255,255,255,0.9);
            margin-bottom: 2rem;
            font-weight: 300;
        }

        .uganda-flag {
            display: inline-block;
            width: 40px;
            height: 30px;
            background: linear-gradient(to bottom, #000 33%, #fcdc00 33%, #fcdc00 66%, #e74c3c 66%);
            border-radius: 4px;
            margin-left: 10px;
            position: relative;
        }

        .uganda-flag::after {
            content: '🕊️';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 12px;
        }

        /* Floating Taxi Animation */
        .floating-taxi {
            position: absolute;
            right: 10%;
            top: 50%;
            transform: translateY(-50%);
            font-size: 8rem;
            color: var(--secondary-color);
            animation: float 3s ease-in-out infinite;
            text-shadow: 0 10px 20px rgba(0,0,0,0.3);
        }

        @keyframes float {
            0%, 100% { transform: translateY(-50%) translateX(0px) rotate(0deg); }
            50% { transform: translateY(-60%) translateX(10px) rotate(2deg); }
        }

        /* Login Button Styles */
        .login-btn {
            background: linear-gradient(135deg, var(--secondary-color) 0%, #f39c12 100%);
            border: none;
            padding: 15px 40px;
            font-size: 1.2rem;
            font-weight: 600;
            border-radius: 50px;
            color: var(--dark-color);
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(252, 220, 0, 0.3);
            position: relative;
            overflow: hidden;
        }

        .login-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s;
        }

        .login-btn:hover::before {
            left: 100%;
        }

        .login-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 35px rgba(252, 220, 0, 0.4);
            color: var(--dark-color);
            text-decoration: none;
        }

        .login-btn:active {
            transform: translateY(-1px);
        }

        /* Features Section */
        .features-section {
            padding: 80px 0;
            background: var(--light-color);
        }

        .feature-card {
            background: white;
            border-radius: 20px;
            padding: 40px 30px;
            text-align: center;
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.05);
            height: 100%;
        }

        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }

        .feature-icon {
            font-size: 3rem;
            color: var(--primary-color);
            margin-bottom: 20px;
        }

        .feature-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 15px;
        }

        .feature-description {
            color: #666;
            line-height: 1.6;
        }

        /* Stats Section */
        .stats-section {
            background: var(--primary-color);
            padding: 60px 0;
            color: white;
        }

        .stat-item {
            text-align: center;
            padding: 20px;
        }

        .stat-number {
            font-size: 3rem;
            font-weight: 700;
            color: var(--secondary-color);
            display: block;
        }

        .stat-label {
            font-size: 1.1rem;
            margin-top: 10px;
            opacity: 0.9;
        }

        /* Footer */
        .footer {
            background: var(--dark-color);
            color: white;
            padding: 40px 0;
            text-align: center;
        }

        /* Chart Box Styles */
        .analytics-preview {
            padding: 80px 0;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        }
        
        .chart-container {
            background-color: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            overflow: hidden;
        }
        
        .chart-header {
            background: linear-gradient(to right, var(--primary-color), #1e3a24);
            color: white;
            padding: 20px;
            text-align: center;
        }
        
        .chart-header h2 {
            font-size: 24px;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .chart-header p {
            opacity: 0.8;
            font-size: 16px;
        }
        
        .chart-controls {
            display: flex;
            background-color: #f5f7fa;
            padding: 10px 20px;
            border-bottom: 1px solid #e0e6ed;
        }
        
        .chart-btn {
            flex: 1;
            padding: 12px;
            margin: 0 5px;
            border: none;
            background: var(--primary-color);
            color: white;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .chart-btn:hover {
            background: #1e3a24;
            transform: translateY(-2px);
        }
        
        .chart-btn.active {
            background: #1e3a24;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .chart-wrapper {
            padding: 20px;
            height: 400px;
            position: relative;
        }
        
        canvas {
            width: 100% !important;
            height: 100% !important;
        }
        
        .chart-footer {
            background-color: #f5f7fa;
            padding: 15px 20px;
            text-align: center;
            font-size: 14px;
            color: #5a6b8c;
            border-top: 1px solid #e0e6ed;
        }
        
        .chart-footer a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
        }
        
        /* Chatbox Styles */
        .chatbox-container {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1000;
            width: 350px;
            max-width: 90%;
            transition: all 0.3s ease;
        }
        
        .chatbox-header {
            background: linear-gradient(to right, var(--primary-color), #1e3a24);
            color: white;
            padding: 15px 20px;
            border-top-left-radius: 15px;
            border-top-right-radius: 15px;
            display: flex;
            align-items: center;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .chatbox-header i {
            margin-right: 10px;
            font-size: 1.2rem;
        }
        
        .chatbox-header h3 {
            font-size: 1.1rem;
            margin: 0;
            flex-grow: 1;
        }
        
        .chatbox-toggle {
            background: none;
            border: none;
            color: white;
            font-size: 1.2rem;
            cursor: pointer;
        }
        
        .chatbox-body {
            background: white;
            border: 1px solid #e0e6ed;
            border-top: none;
            border-bottom-left-radius: 15px;
            border-bottom-right-radius: 15px;
            height: 400px;
            display: flex;
            flex-direction: column;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .chat-messages {
            flex-grow: 1;
            padding: 15px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        
        .message {
            max-width: 80%;
            padding: 10px 15px;
            border-radius: 18px;
            font-size: 0.9rem;
            animation: fadeIn 0.3s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .message.user {
            background: var(--primary-color);
            color: white;
            align-self: flex-end;
            border-bottom-right-radius: 5px;
        }
        
        .message.bot {
            background: #f0f4f8;
            color: var(--dark-color);
            align-self: flex-start;
            border-bottom-left-radius: 5px;
        }
        
        .chat-input-area {
            padding: 15px;
            border-top: 1px solid #e0e6ed;
            background: #f8f9fa;
            display: flex;
            gap: 10px;
        }
        
        .chat-input {
            flex-grow: 1;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 50px;
            font-size: 0.9rem;
            outline: none;
        }
        
        .chat-input:focus {
            border-color: var(--primary-color);
        }
        
        .send-btn {
            background: var(--secondary-color);
            color: var(--dark-color);
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .send-btn:hover {
            background: #f39c12;
            transform: scale(1.05);
        }
        
        .info-options {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            padding: 0 15px 15px;
        }
        
        .info-btn {
            background: var(--primary-color);
            color: white;
            border: none;
            padding: 8px 10px;
            border-radius: 8px;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
        }
        
        .info-btn:hover {
            background: #1e3a24;
        }
        
        .chatbox-minimized .chatbox-body {
            display: none;
        }
        
        .chatbox-minimized {
            width: 250px;
        }
        
        .system-alert {
            background: #f8f9fa;
            border: 1px solid #e0e6ed;
            border-radius: 8px;
            padding: 10px;
            font-size: 0.8rem;
            text-align: center;
            margin-top: 10px;
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2.5rem;
            }
            
            .floating-taxi {
                font-size: 4rem;
                right: 5%;
            }
            
            .hero-subtitle {
                font-size: 1.1rem;
            }
            
            .login-btn {
                padding: 12px 30px;
                font-size: 1.1rem;
            }
            
            .chart-controls {
                flex-direction: column;
            }
            
            .chart-btn {
                margin: 5px 0;
            }
            
            .chart-wrapper {
                height: 300px;
            }
            
            .chatbox-container {
                width: 300px;
                right: 10px;
                bottom: 10px;
            }
        }

        /* Loading Animation */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: var(--primary-color);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 9999;
            transition: opacity 0.5s ease;
        }

        .loading-spinner {
            width: 60px;
            height: 60px;
            border: 4px solid rgba(252, 220, 0, 0.3);
            border-top: 4px solid var(--secondary-color);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Particles Animation */
        .particles {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            z-index: 1;
        }

        .particle {
            position: absolute;
            background: var(--secondary-color);
            border-radius: 50%;
            opacity: 0.7;
            animation: moveParticles 20s linear infinite;
        }

        @keyframes moveParticles {
            0% {
                transform: translateY(100vh) rotate(0deg);
                opacity: 0;
            }
            10% {
                opacity: 0.7;
            }
            90% {
                opacity: 0.7;
            }
            100% {
                transform: translateY(-100vh) rotate(360deg);
                opacity: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div id="loadingOverlay" class="loading-overlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Hero Section -->
    <section class="hero-section">
        <!-- Animated Particles -->
        <div class="particles" id="particles"></div>
        
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-8">
                    <div class="hero-content animate__animated animate__fadeInLeft">
                        <h1 class="hero-title">
                            TaxiFlow Uganda
                            <span class="uganda-flag"></span>
                        </h1>
                        <p class="hero-subtitle">
                            Revolutionizing taxi management across Uganda with smart technology, 
                            real-time tracking, and seamless operations for drivers and passengers.
                        </p>
                        <div class="mt-4">
                            <a href="login.php" class="login-btn" id="loginBtn">
                                <i class="fas fa-sign-in-alt me-2"></i>
                                Access System
                            </a>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 d-none d-lg-block">
                    <div class="floating-taxi animate__animated animate__fadeInRight animate__delay-1s">
                        🚕
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="features-section">
        <div class="container">
            <div class="row text-center mb-5">
                <div class="col-12">
                    <h2 class="display-4 font-weight-bold text-primary mb-3">
                        Smart Taxi Management Features
                    </h2>
                    <p class="lead text-muted">
                        Comprehensive solutions for modern taxi operations in Uganda
                    </p>
                </div>
            </div>
            
            <div class="row g-4">
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card animate__animated animate__fadeInUp">
                        <div class="feature-icon">
                            <i class="fas fa-map-marked-alt"></i>
                        </div>
                        <h3 class="feature-title">Real-Time Tracking</h3>
                        <p class="feature-description">
                            Track all vehicles in real-time across Kampala, Entebbe, and beyond with GPS precision.
                        </p>
                    </div>
                </div>
                
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card animate__animated animate__fadeInUp animate__delay-1s">
                        <div class="feature-icon">
                            <i class="fas fa-users-cog"></i>
                        </div>
                        <h3 class="feature-title">Driver Management</h3>
                        <p class="feature-description">
                            Comprehensive driver profiles, licensing, and performance tracking system.
                        </p>
                    </div>
                </div>
                
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card animate__animated animate__fadeInUp animate__delay-2s">
                        <div class="feature-icon">
                            <i class="fas fa-mobile-alt"></i>
                        </div>
                        <h3 class="feature-title">Mobile Integration</h3>
                        <p class="feature-description">
                            Seamless mobile app integration for drivers and dispatch management.
                        </p>
                    </div>
                </div>
                
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card animate__animated animate__fadeInUp animate__delay-3s">
                        <div class="feature-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h3 class="feature-title">Analytics & Reports</h3>
                        <p class="feature-description">
                            Detailed analytics, revenue reports, and business intelligence dashboards.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Analytics Preview Section -->
    <section class="analytics-preview">
        <div class="container">
            <div class="row text-center mb-5">
                <div class="col-12">
                    <h2 class="display-4 font-weight-bold text-primary mb-3">
                        Data Analytics Dashboard
                    </h2>
                    <p class="lead text-muted">
                        Interactive insights into your taxi operations
                    </p>
                </div>
            </div>
            
            <div class="row">
                <div class="col-12">
                    <div class="chart-container">
                        <div class="chart-header">
                            <h2>TaxiFlow Performance Metrics</h2>
                            <p>Real-time data visualization for your taxi business</p>
                        </div>
                        
                        <div class="chart-controls">
                            <button class="chart-btn active" data-type="bar">Revenue</button>
                            <button class="chart-btn" data-type="line">Rides</button>
                            <button class="chart-btn" data-type="pie">Vehicle Distribution</button>
                            <button class="chart-btn" data-type="doughnut">Driver Performance</button>
                        </div>
                        
                        <div class="chart-wrapper">
                            <canvas id="taxiChart"></canvas>
                        </div>
                        
                        <div class="chart-footer">
                            <p>Powered by Chart.js | <a href="#">Export Data</a> | <a href="#">View Full Report</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Stats Section -->
    <section class="stats-section">
        <div class="container">
            <div class="row">
                <div class="col-md-3 col-6">
                    <div class="stat-item">
                        <span class="stat-number" data-count="2500">0</span>
                        <div class="stat-label">Active Taxis</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-item">
                        <span class="stat-number" data-count="50000">0</span>
                        <div class="stat-label">Daily Rides</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-item">
                        <span class="stat-number" data-count="15">0</span>
                        <div class="stat-label">Cities Covered</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-item">
                        <span class="stat-number" data-count="98">0</span>
                        <div class="stat-label">Satisfaction %</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <p>&copy; <?php echo date('Y'); ?> TaxiFlow Uganda. Empowering transportation across the Pearl of Africa.</p>
                    <p class="mt-2">
                        <i class="fas fa-phone me-2"></i> +256 700 123 456 |
                        <i class="fas fa-envelope me-2 ms-3"></i> info@taxiflow.ug |
                        <i class="fas fa-map-marker-alt me-2 ms-3"></i> Kampala, Uganda
                    </p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Taxi Chatbox - Updated to ATMS Information Assistant -->
    <div class="chatbox-container" id="chatboxContainer">
        <div class="chatbox-header" id="chatboxHeader">
            <i class="fas fa-info-circle"></i>
            <h3>ATMS Information Assistant</h3>
            <button class="chatbox-toggle" id="chatboxToggle">
                <i class="fas fa-minus"></i>
            </button>
        </div>
        <div class="chatbox-body" id="chatboxBody">
            <div class="chat-messages" id="chatMessages">
                <div class="message bot">
                    <strong>ATMS Assistant:</strong> Hello! 👋 I'm here to provide information about our Automated Taxi Management System for Old Taxi Park Kampala.
                </div>
                <div class="message bot">
                    You can ask about system features, how it works, or the benefits. Try one of these quick options:
                </div>
                <div class="info-options">
                    <button class="info-btn" data-option="overview">System Overview</button>
                    <button class="info-btn" data-option="features">Key Features</button>
                    <button class="info-btn" data-option="benefits">Benefits</button>
                    <button class="info-btn" data-option="architecture">System Architecture</button>
                </div>
                <div class="system-alert">
                    <i class="fas fa-lightbulb"></i> ATMS reduces waiting times by 40% and eliminates corruption
                </div>
            </div>
            <div class="chat-input-area">
                <input type="text" class="chat-input" id="chatInput" placeholder="Ask about our taxi management system...">
                <button class="send-btn" id="sendBtn">
                    <i class="fas fa-paper-plane"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // Loading screen
        window.addEventListener('load', function() {
            setTimeout(function() {
                document.getElementById('loadingOverlay').style.opacity = '0';
                setTimeout(function() {
                    document.getElementById('loadingOverlay').style.display = 'none';
                }, 500);
            }, 1000);
        });

        // Animated Counter
        function animateCounter(element, target) {
            let current = 0;
            const increment = target / 100;
            const timer = setInterval(() => {
                current += increment;
                if (current >= target) {
                    current = target;
                    clearInterval(timer);
                }
                element.textContent = Math.floor(current);
            }, 20);
        }

        // Initialize counters when visible
        const observerOptions = {
            threshold: 0.5
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const counters = entry.target.querySelectorAll('.stat-number');
                    counters.forEach(counter => {
                        const target = parseInt(counter.dataset.count);
                        animateCounter(counter, target);
                    });
                    observer.unobserve(entry.target);
                }
            });
        }, observerOptions);

        observer.observe(document.querySelector('.stats-section'));

        // Create floating particles
        function createParticles() {
            const particlesContainer = document.getElementById('particles');
            const particleCount = 50;

            for (let i = 0; i < particleCount; i++) {
                const particle = document.createElement('div');
                particle.className = 'particle';
                particle.style.left = Math.random() * 100 + '%';
                particle.style.width = Math.random() * 6 + 2 + 'px';
                particle.style.height = particle.style.width;
                particle.style.animationDelay = Math.random() * 20 + 's';
                particle.style.animationDuration = (Math.random() * 10 + 10) + 's';
                particlesContainer.appendChild(particle);
            }
        }

        // Login button click effect
        document.getElementById('loginBtn').addEventListener('click', function(e) {
            // Add loading state
            this.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Redirecting...';
            this.style.pointerEvents = 'none';
            
            // Redirect after short delay for better UX
            setTimeout(() => {
                window.location.href = 'login.php';
            }, 800);
        });

        // Initialize particles
        createParticles();

        // Add scroll effect to navbar (if you add one later)
        window.addEventListener('scroll', function() {
            const scrolled = window.pageYOffset;
            const parallax = document.querySelector('.floating-taxi');
            if (parallax) {
                const speed = scrolled * 0.5;
                parallax.style.transform = `translateY(calc(-50% + ${speed}px)) translateX(10px)`;
            }
        });

        // Feature cards hover effect
        document.querySelectorAll('.feature-card').forEach(card => {
            card.addEventListener('mouseenter', function() {
                this.style.borderColor = 'var(--secondary-color)';
            });
            
            card.addEventListener('mouseleave', function() {
                this.style.borderColor = 'rgba(0,0,0,0.05)';
            });
        });

        // Taxi Analytics Chart
        const taxiChartCtx = document.getElementById('taxiChart').getContext('2d');
        const chartButtons = document.querySelectorAll('.chart-btn');
        
        // Taxi-themed data
        const taxiData = {
            labels: ['Kampala', 'Entebbe', 'Jinja', 'Mbarara', 'Gulu', 'Mbale'],
            datasets: [{
                label: 'Daily Revenue (UGX)',
                data: [2500000, 1800000, 1200000, 900000, 850000, 750000],
                backgroundColor: [
                    'rgba(44, 85, 48, 0.7)',
                    'rgba(252, 220, 0, 0.7)',
                    'rgba(231, 76, 60, 0.7)',
                    'rgba(39, 174, 96, 0.7)',
                    'rgba(52, 152, 219, 0.7)',
                    'rgba(155, 89, 182, 0.7)'
                ],
                borderColor: [
                    'rgba(44, 85, 48, 1)',
                    'rgba(252, 220, 0, 1)',
                    'rgba(231, 76, 60, 1)',
                    'rgba(39, 174, 96, 1)',
                    'rgba(52, 152, 219, 1)',
                    'rgba(155, 89, 182, 1)'
                ],
                borderWidth: 1
            }]
        };
        
        // Chart configuration
        const taxiConfig = {
            type: 'bar',
            data: taxiData,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            font: {
                                size: 14,
                                family: "'Poppins', sans-serif"
                            }
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                        titleFont: {
                            size: 16,
                            family: "'Poppins', sans-serif"
                        },
                        bodyFont: {
                            size: 14,
                            family: "'Poppins', sans-serif"
                        },
                        callbacks: {
                            label: function(context) {
                                return `UGX ${context.raw.toLocaleString()}`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        },
                        ticks: {
                            font: {
                                size: 12,
                                family: "'Poppins', sans-serif"
                            },
                            callback: function(value) {
                                return 'UGX ' + value.toLocaleString();
                            }
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            font: {
                                size: 12,
                                family: "'Poppins', sans-serif"
                            }
                        }
                    }
                }
            }
        };
        
        // Create initial chart
        let taxiChart = new Chart(taxiChartCtx, taxiConfig);
        
        // Chart type switching functionality
        chartButtons.forEach(button => {
            button.addEventListener('click', () => {
                // Update active button
                chartButtons.forEach(btn => btn.classList.remove('active'));
                button.classList.add('active');
                
                // Update chart data based on selection
                switch(button.dataset.type) {
                    case 'bar':
                        taxiConfig.data.datasets[0].label = 'Daily Revenue (UGX)';
                        taxiConfig.data.datasets[0].data = [2500000, 1800000, 1200000, 900000, 850000, 750000];
                        taxiConfig.data.labels = ['Kampala', 'Entebbe', 'Jinja', 'Mbarara', 'Gulu', 'Mbale'];
                        break;
                    case 'line':
                        taxiConfig.data.datasets[0].label = 'Daily Rides';
                        taxiConfig.data.datasets[0].data = [1250, 950, 700, 520, 480, 410];
                        taxiConfig.data.labels = ['Kampala', 'Entebbe', 'Jinja', 'Mbarara', 'Gulu', 'Mbale'];
                        break;
                    case 'pie':
                        taxiConfig.data.datasets[0].label = 'Vehicle Distribution';
                        taxiConfig.data.datasets[0].data = [35, 25, 15, 10, 8, 7];
                        taxiConfig.data.labels = ['Sedans', 'SUVs', 'Minivans', 'Luxury', 'Vans', 'Others'];
                        break;
                    case 'doughnut':
                        taxiConfig.data.datasets[0].label = 'Driver Ratings';
                        taxiConfig.data.datasets[0].data = [45, 30, 15, 7, 3];
                        taxiConfig.data.labels = ['5 Stars', '4 Stars', '3 Stars', '2 Stars', '1 Star'];
                        break;
                }
                
                // Destroy current chart
                taxiChart.destroy();
                
                // Create new chart based on button type
                taxiConfig.type = button.dataset.type;
                taxiChart = new Chart(taxiChartCtx, taxiConfig);
            });
        });

        // Chatbox Functionality - Updated for ATMS Information
        const chatboxContainer = document.getElementById('chatboxContainer');
        const chatboxHeader = document.getElementById('chatboxHeader');
        const chatboxBody = document.getElementById('chatboxBody');
        const chatboxToggle = document.getElementById('chatboxToggle');
        const chatMessages = document.getElementById('chatMessages');
        const chatInput = document.getElementById('chatInput');
        const sendBtn = document.getElementById('sendBtn');
        const infoOptions = document.querySelectorAll('.info-btn');
        
        let isMinimized = false;
        
        // Toggle chatbox
        chatboxToggle.addEventListener('click', () => {
            isMinimized = !isMinimized;
            chatboxContainer.classList.toggle('chatbox-minimized', isMinimized);
            chatboxToggle.innerHTML = isMinimized ? '<i class="fas fa-plus"></i>' : '<i class="fas fa-minus"></i>';
        });
        
        // Send message function
        function sendMessage(message, isUser = true) {
            if (message.trim() === '') return;
            
            // Create message element
            const messageDiv = document.createElement('div');
            messageDiv.className = `message ${isUser ? 'user' : 'bot'}`;
            messageDiv.innerHTML = isUser 
                ? `<strong>You:</strong> ${message}`
                : `<strong>ATMS Assistant:</strong> ${message}`;
            
            // Add to chat
            chatMessages.appendChild(messageDiv);
            
            // Scroll to bottom
            chatMessages.scrollTop = chatMessages.scrollHeight;
            
            // Clear input
            if (isUser) chatInput.value = '';
        }
        
        // Handle send button click
        sendBtn.addEventListener('click', () => {
            const message = chatInput.value.trim();
            if (message) {
                sendMessage(message);
                
                // Simulate bot response after delay
                setTimeout(() => {
                    const lowerMessage = message.toLowerCase();
                    
                    if (lowerMessage.includes('overview') || lowerMessage.includes('what') || lowerMessage.includes('about')) {
                        sendMessage('The Automated Taxi Management System (ATMS) transforms operations at Old Taxi Park Kampala by replacing manual processes with digital automation. It addresses congestion, corruption, and delays through a token-based queuing system, real-time tracking, and digital payments.', false);
                        sendMessage('Key components include: driver registration, FIFO queue management, real-time slot monitoring, and analytics dashboards for administrators.', false);
                    } 
                    else if (lowerMessage.includes('feature') || lowerMessage.includes('doe')) {
                        sendMessage('Our system includes these key features:', false);
                        sendMessage('1. <strong>Automated Queue Management</strong>: FIFO-based token system replaces manual allocation', false);
                        sendMessage('2. <strong>Real-time Tracking</strong>: GPS monitoring of taxis and available slots', false);
                        sendMessage('3. <strong>Digital Payments</strong>: Mobile money integration for transparent transactions', false);
                        sendMessage('4. <strong>Analytics Dashboard</strong>: Real-time reporting on operations and performance', false);
                    } 
                    else if (lowerMessage.includes('benefit') || lowerMessage.includes('advantage') || lowerMessage.includes('why')) {
                        sendMessage('The ATMS provides significant benefits:', false);
                        sendMessage('✅ <strong>90% reduction</strong> in corruption incidents', false);
                        sendMessage('✅ <strong>40% decrease</strong> in average waiting times', false);
                        sendMessage('✅ <strong>87.5% of stakeholders</strong> willing to adopt the system', false);
                        sendMessage('✅ <strong>Real-time data</strong> for better decision making', false);
                    }
                    else if (lowerMessage.includes('architecture') || lowerMessage.includes('built') || lowerMessage.includes('technolog')) {
                        sendMessage('The system follows a three-tier architecture:', false);
                        sendMessage('1. <strong>Presentation Layer</strong>: Web and mobile interfaces (HTML, CSS, JavaScript)', false);
                        sendMessage('2. <strong>Application Layer</strong>: PHP backend for business logic and processing', false);
                        sendMessage('3. <strong>Data Layer</strong>: MySQL database for storing all operational data', false);
                        sendMessage('We also integrate with Google Maps API for real-time location tracking.', false);
                    }
                    else if (lowerMessage.includes('stakeholder') || lowerMessage.includes('user')) {
                        sendMessage('Our stakeholders include:', false);
                        sendMessage('🚕 <strong>Taxi Drivers (75%)</strong>: Primary users who interact daily with the system', false);
                        sendMessage('👔 <strong>Stage Chairmen (10%)</strong>: Manage daily dispatches and operations', false);
                        sendMessage('📋 <strong>Park Officials (2.5%)</strong>: Oversee overall park management', false);
                        sendMessage('👥 <strong>Passengers (10%)</strong>: Benefit from reduced waiting times', false);
                        sendMessage('65% of stakeholders use smartphones daily, enabling easy adoption.', false);
                    }
                    else if (lowerMessage.includes('problem') || lowerMessage.includes('solve') || lowerMessage.includes('issue')) {
                        sendMessage('The ATMS solves critical problems at Old Taxi Park:', false);
                        sendMessage('❌ <strong>Congestion</strong>: Manual processes cause bottlenecks during peak hours', false);
                        sendMessage('❌ <strong>Corruption</strong>: 70% of stakeholders report bribery in slot allocation', false);
                        sendMessage('❌ <strong>Inefficiency</strong>: No real-time data leads to poor decision making', false);
                        sendMessage('❌ <strong>Lack of Transparency</strong>: No verifiable records of transactions', false);
                    }
                    else {
                        sendMessage('I can provide information about our Automated Taxi Management System. You can ask about:', false);
                        sendMessage('• System overview and purpose', false);
                        sendMessage('• Key features and benefits', false);
                        sendMessage('• Technical architecture', false);
                        sendMessage('• Stakeholder information', false);
                        sendMessage('• Problems we solve', false);
                    }
                }, 1000);
            }
        });
        
        // Handle Enter key in input
        chatInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                sendBtn.click();
            }
        });
        
        // Handle information options
        infoOptions.forEach(option => {
            option.addEventListener('click', () => {
                const action = option.dataset.option;
                let message = '';
                
                switch(action) {
                    case 'overview':
                        message = 'Tell me about the ATMS system overview';
                        break;
                    case 'features':
                        message = 'What are the key features of ATMS?';
                        break;
                    case 'benefits':
                        message = 'What benefits does ATMS provide?';
                        break;
                    case 'architecture':
                        message = 'What is the technical architecture of ATMS?';
                        break;
                }
                
                sendMessage(message);
                
                setTimeout(() => {
                    if (action === 'overview') {
                        sendMessage('The Automated Taxi Management System (ATMS) is a comprehensive solution designed to digitize operations at Old Taxi Park Kampala. It replaces manual, corruption-prone processes with an automated, transparent system.', false);
                        sendMessage('Key components include digital driver registration, FIFO-based token allocation, real-time slot monitoring, mobile payments, and analytics dashboards. The system reduces average processing time from 45 minutes to under 10 minutes.', false);
                    } else if (action === 'features') {
                        sendMessage('Our system includes these innovative features:', false);
                        sendMessage('1. <strong>Token-Based Queueing</strong>: Automated FIFO system for fair slot allocation', false);
                        sendMessage('2. <strong>Real-Time Tracking</strong>: GPS monitoring of all taxis and available slots', false);
                        sendMessage('3. <strong>Digital Payments</strong>: Mobile money integration for fee collection', false);
                        sendMessage('4. <strong>Automated Reporting</strong>: Real-time dashboards for performance monitoring', false);
                        sendMessage('5. <strong>Incident Management</strong>: Digital reporting of issues and disruptions', false);
                    } else if (action === 'benefits') {
                        sendMessage('Implementing ATMS provides significant benefits:', false);
                        sendMessage('⏱️ <strong>40% reduction</strong> in average waiting times', false);
                        sendMessage('📉 <strong>90% decrease</strong> in corruption incidents', false);
                        sendMessage('💳 <strong>100% transparent</strong> financial transactions', false);
                        sendMessage('📊 <strong>Real-time data</strong> for operational decisions', false);
                        sendMessage('😊 <strong>Higher satisfaction</strong> among drivers and passengers', false);
                    } else if (action === 'architecture') {
                        sendMessage('The ATMS uses a robust three-tier architecture:', false);
                        sendMessage('<strong>Presentation Layer</strong>: Responsive web interface using HTML5, CSS3, and Bootstrap', false);
                        sendMessage('<strong>Application Layer</strong>: PHP backend handling business logic and processing', false);
                        sendMessage('<strong>Data Layer</strong>: MySQL database for storing all operational records', false);
                        sendMessage('We integrate with Google Maps API for location services and use XAMPP for local development environment.', false);
                    }
                }, 800);
            });
        });
        
        // Auto-open chatbox after 8 seconds
        setTimeout(() => {
            if (!isMinimized) {
                chatboxContainer.style.transform = 'scale(1.05)';
                setTimeout(() => {
                    chatboxContainer.style.transform = 'scale(1)';
                }, 300);
                
                // Add welcome message if no messages yet
                if (chatMessages.children.length <= 4) {
                    setTimeout(() => {
                        sendMessage('Did you know? Our system reduces average waiting times by 40% and has 87.5% stakeholder adoption rate!', false);
                    }, 1000);
                }
            }
        }, 8000);

        console.log('🚕 TaxiFlow Uganda System Initialized');
        console.log('💬 ATMS Information Assistant Ready');
        console.log('🇺🇬 Welcome to the Pearl of Africa!');
    </script>
</body>
</html>