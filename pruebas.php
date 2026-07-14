<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Corpitelecom - Seguridad y Telecomunicaciones</title>
    <link rel="icon" type="image/png" href="images/LOGO_CORPITELECOM.png">
    
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    
    <style>
        :root {
            /* PALETA NARANJA Y CARBÓN */
            --color-principal: #E67E22;    
            --color-secundario: #1C2431;   
            --naranja-brillante: #F39C12;  
            --negro-pro: #0D121D;          
            --glass: rgba(255, 255, 255, 0.03);
            --border-glass: rgba(230, 126, 34, 0.2);
            --texto-gris: #A0AEC0;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; scroll-behavior: smooth; }

        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background-color: var(--negro-pro);
            color: #ffffff;
            overflow-x: hidden;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 40px;
        }

        /* FONDO DINÁMICO */
        .bg-mesh {
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            background: radial-gradient(circle at 50% 50%, rgba(230, 126, 34, 0.08) 0%, #0d121d 100%);
            z-index: -1;
        }

        /* NAVEGACIÓN */
        .nav {
            position: fixed;
            top: 0; width: 100%;
            background: rgba(13, 18, 29, 0.95);
            backdrop-filter: blur(15px);
            z-index: 1000;
            padding: 15px 0;
            border-bottom: 1px solid var(--border-glass);
        }

        .nav-container {
            display: flex; justify-content: space-between; align-items: center;
            max-width: 1200px; margin: 0 auto; padding: 0 40px;
        }

        .logo { display: flex; align-items: center; gap: 12px; text-decoration: none; }
        .logo-img { width: 50px; filter: drop-shadow(0 0 5px var(--color-principal)); }
        .logo-text { font-size: 1.4rem; font-weight: 800; color: #fff; letter-spacing: 1px; }

        .nav-links { display: flex; list-style: none; gap: 25px; }
        .nav-links a { 
            color: #fff; text-decoration: none; font-size: 0.85rem; 
            font-weight: 600; text-transform: uppercase; transition: 0.3s;
        }
        .nav-links a:hover { color: var(--color-principal); text-shadow: 0 0 10px var(--color-principal); }

        /* HERO */
        .hero {
            min-height: 100vh; display: flex; align-items: center;
            padding-top: 100px; position: relative;
        }

        .hero-content { display: grid; grid-template-columns: 1fr 1fr; gap: 60px; align-items: center; }
        .hero-text h1 { font-size: clamp(2.5rem, 6vw, 4rem); line-height: 1.1; margin-bottom: 25px; }
        .hero-text span { color: var(--color-principal); text-shadow: 0 0 20px rgba(230, 126, 34, 0.3); }
        .hero-text p { font-size: 1.2rem; color: var(--texto-gris); margin-bottom: 45px; line-height: 1.6; }
        
        .cta-button {
            display: inline-block; padding: 18px 45px;
            background: linear-gradient(45deg, var(--color-principal), var(--naranja-brillante));
            color: white; text-decoration: none;
            border-radius: 50px; font-weight: 800; text-transform: uppercase;
            box-shadow: 0 10px 30px rgba(230, 126, 34, 0.2); transition: 0.4s;
        }

        .cta-button:hover { transform: scale(1.05); box-shadow: 0 15px 40px rgba(230, 126, 34, 0.4); }

        /* ICONOS FLOTANTES */
        .camera-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }
        .camera-icon {
            background: var(--glass); border: 1px solid var(--border-glass);
            height: 140px; display: flex; align-items: center; justify-content: center;
            font-size: 3rem; border-radius: 20px; transition: 0.5s;
            animation: float 4s ease-in-out infinite;
        }
        .camera-icon:nth-child(even) { animation-delay: 2s; }

        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-15px); }
        }

        /* SERVICIOS */
        .services { padding: 100px 0; }
        .section-title { text-align: center; font-size: 2.5rem; margin-bottom: 60px; }
        .section-title span { color: var(--color-principal); }

        .services-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px; }
        .service-card {
            background: linear-gradient(145deg, rgba(255,255,255,0.05), rgba(255,255,255,0.01));
            padding: 40px; border-radius: 20px; border: 1px solid var(--border-glass);
            transition: 0.4s; position: relative; overflow: hidden;
        }
        .service-card:hover { transform: translateY(-10px); border-color: var(--color-principal); }
        .service-icon { font-size: 2.5rem; margin-bottom: 20px; display: block; filter: drop-shadow(0 0 10px var(--color-principal)); }

        /* STATS */
        .stats { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-top: 40px; }
        .stat-card {
            background: var(--color-secundario); padding: 30px; border-radius: 15px;
            text-align: center; border: 1px solid var(--border-glass);
        }
        .stat-number { display: block; font-size: 3rem; font-weight: 800; color: var(--color-principal); }

        /* CONTACTO Y MAPA (ESTILO GRUPO CORPI) */
        .contact-item {
            background: var(--glass); border-left: 4px solid var(--color-principal);
            padding: 25px; margin-bottom: 20px; border-radius: 0 15px 15px 0;
            transition: 0.3s;
        }
        .contact-item:hover { background: rgba(230, 126, 34, 0.1); }
        .contact-item h4 { color: var(--color-principal); margin-bottom: 8px; }
        .contact-item p { color: var(--texto-gris); white-space: pre-line; line-height: 1.5; }

        .map-wrapper {
            border-radius: 20px; overflow: hidden; border: 2px solid var(--border-glass);
            box-shadow: 0 0 30px rgba(230, 126, 34, 0.1);
            height: 400px;
        }

        /* WHATSAPP */
        .whatsapp-btn {
            position: fixed; bottom: 30px; right: 30px;
            width: 65px; height: 65px; z-index: 1000;
        }
        .whatsapp-btn img {
            width: 100%; height: 100%; object-fit: contain;
            filter: drop-shadow(0 8px 15px rgba(0,0,0,0.5));
            animation: pulse-wa 2s infinite;
        }

        @keyframes pulse-wa {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }

        .footer { padding: 40px 0; text-align: center; color: #555; border-top: 1px solid var(--border-glass); }

        @media (max-width: 992px) {
            .hero-content { grid-template-columns: 1fr; text-align: center; }
            .camera-grid { max-width: 400px; margin: 40px auto; }
            .nav-links { display: none; }
            .container { padding: 0 20px; }
        }
    </style>
</head>
<body>

    <div class="bg-mesh"></div>

    <a href="https://wa.me/524933160556" class="whatsapp-btn" target="_blank">
        <img src="images/logo-whatsapp.png" alt="WhatsApp Corpitelecom">
    </a>

    <nav class="nav">
        <div class="nav-container">
            <a href="#inicio" class="logo">
                <img src="images/LOGO_CORPITELECOM.png" alt="Corpitelecom" class="logo-img">
                <span class="logo-text">CORPITELECOM</span>
            </a>
            <ul class="nav-links">
                <li><a href="#inicio">Inicio</a></li>
                <li><a href="#servicios">Servicios</a></li>
                <li><a href="#nosotros">Nosotros</a></li>
                <li><a href="#contacto">Contacto</a></li>
            </ul>
        </div>
    </nav>

    <section id="inicio" class="hero">
        <div class="container">
            <div class="hero-content">
                <div class="hero-text" data-aos="fade-right">
                    <h1>Conectividad <span>Total</span></h1>
                    <p>Integración experta de cámaras, cercas eléctricas, alarmas, cableado estructurado y servicios Izzi en San Luis Potosí.</p>
                    <a href="#contacto" class="cta-button">Cotizar Servicio</a>
                </div>
                <div class="hero-visual" data-aos="zoom-in">
                    <div class="camera-grid">
                        <div class="camera-icon">🌐</div>
                        <div class="camera-icon">🚨</div>
                        <div class="camera-icon">📡</div>
                        <div class="camera-icon">⚡</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="servicios" class="services">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Soluciones <span>Integrales</span></h2>
            <div class="services-grid">
                <div class="service-card" data-aos="flip-left">
                    <span class="service-icon">📹</span>
                    <h3>CCTV Avanzado</h3>
                    <p>Cámaras de alta definición con análisis de video inteligente para hogar e industria.</p>
                </div>
                <div class="service-card" data-aos="flip-left" data-aos-delay="100">
                    <span class="service-icon">⚡</span>
                    <h3>Cercas Eléctricas</h3>
                    <p>Protección perimetral de alto voltaje con sistemas de alerta temprana certificados.</p>
                </div>
                <div class="service-card" data-aos="flip-left" data-aos-delay="200">
                    <span class="service-icon">🔔</span>
                    <h3>Alarmas de Intrusión</h3>
                    <p>Sistemas de alarma monitoreados con sensores de movimiento de última generación.</p>
                </div>
                <div class="service-card" data-aos="flip-left">
                    <span class="service-icon">🧬</span>
                    <h3>Cableado Estructurado</h3>
                    <p>Diseño e instalación de redes de voz y datos para una conectividad sin fallas.</p>
                </div>
                <div class="service-card" data-aos="flip-left" data-aos-delay="100">
                    <span class="service-icon">🌐</span>
                    <h3>Servicios IZZI</h3>
                    <p>Distribuidor autorizado para soluciones de internet, telefonía y entretenimiento.</p>
                </div>
                <div class="service-card" data-aos="flip-left" data-aos-delay="200">
                    <span class="service-icon">🛠️</span>
                    <h3>Soporte Técnico</h3>
                    <p>Mantenimiento especializado para que tus sistemas operen siempre al 100%.</p>
                </div>
            </div>
        </div>
    </section>

    <section id="nosotros" class="about">
        <div class="container">
            <div class="hero-content">
                <div data-aos="fade-up">
                    <h2 class="section-title" style="text-align: left;">Experiencia en <span>Telecomunicaciones</span></h2>
                    <p>Brindamos tranquilidad y eficiencia a través de tecnología de punta. No solo instalamos, diseñamos soluciones.</p>
                    <ul style="list-style: none; margin-top: 20px; color: var(--color-principal); font-weight: bold;">
                        <li>🚀 Redes de alta velocidad</li>
                        <li>🛡️ Seguridad perimetral inteligente</li>
                        <li>👨‍🔧 Instalaciones bajo norma técnica</li>
                    </ul>
                </div>
                <div class="stats">
                    <div class="stat-card">
                        <span class="stat-number" data-target="450">0</span>
                        <p>Proyectos Ok</p>
                    </div>
                    <div class="stat-card">
                        <span class="stat-number" data-target="100">0</span>
                        <p>% Eficacia</p>
                    </div>
                    <div class="stat-card">
                        <span class="stat-number" data-target="24">0</span>
                        <p>/7 Atención</p>
                    </div>
                    <div class="stat-card">
                        <span class="stat-number" data-target="8">0</span>
                        <p>Años Exp.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="contacto" class="contact" style="padding: 100px 0;">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Ponte en <span>Contacto</span></h2>
            <div class="hero-content">
                <div class="contact-info">
                    <div class="contact-item" data-aos="fade-right">
                        <h4>📍 Ubicación</h4>
                        <p>Villa de Pozos, San Luis Potosí, México</p>
                    </div>
                    <div class="contact-item" data-aos="fade-right" data-aos-delay="100">
                        <h4>🕒 Horarios de Atención</h4>
                        <p>Lun - Vie: 8:00 AM - 6:00 PM
                        Sáb: 9:00 AM - 5:00 PM
                        Dom: 11:00 AM - 4:00 PM</p>
                    </div>
                    <div class="contact-item" data-aos="fade-right" data-aos-delay="200">
                        <h4>📧 Ventas y Soporte</h4>
                        <p>ventas@grupocorpimx.com</p>
                    </div>
                </div>
                <div class="map-wrapper" data-aos="zoom-in">
                    <iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d14781.986604859086!2d-100.8876408!3d22.0880193!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x842aa1ceb047537b%3A0xc3f63770f1a94236!2sVilla%20de%20Pozos%2C%20S.L.P.!5e0!3m2!1ses-419!2smx!4v1700000000000!5m2!1ses-419!2smx" width="100%" height="400" style="border:0;" allowfullscreen="" loading="lazy"></iframe>
                </div>
            </div>
        </div>
    </section>

    <footer class="footer">
        <p>© 2026 CORPITELECOM | Conectando tu seguridad</p>
    </footer>

    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({ duration: 1000, once: true });

        // Lógica de los contadores numéricos
        const counters = document.querySelectorAll('.stat-number');
        const speed = 200;

        const startCounters = () => {
            counters.forEach(counter => {
                const updateCount = () => {
                    const target = +counter.getAttribute('data-target');
                    const count = +counter.innerText;
                    const inc = target / speed;
                    if (count < target) {
                        counter.innerText = Math.ceil(count + inc);
                        setTimeout(updateCount, 15);
                    } else {
                        counter.innerText = target;
                        if(target === 100) counter.innerText += "%";
                        if(target === 450) counter.innerText += "+";
                    }
                };
                updateCount();
            });
        };

        let animated = false;
        window.addEventListener('scroll', () => {
            const stats = document.querySelector('.stats');
            if (stats) {
                const statsPos = stats.getBoundingClientRect().top;
                if (statsPos < window.innerHeight && !animated) {
                    startCounters();
                    animated = true;
                }
            }
        });
    </script>
</body>
</html>