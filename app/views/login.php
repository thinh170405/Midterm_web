<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - TaskMaster PWA</title>
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#8b5cf6">
    <link rel="apple-touch-icon" sizes="180x180" href="public/favicon_io/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="32x32" href="public/favicon_io/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="public/favicon_io/favicon-16x16.png">
    <link rel="shortcut icon" href="public/favicon_io/favicon.ico">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="public/css/style.css">
    <style>
        /* Tùy biến giao diện Đăng nhập chuẩn Premium Soft UI */
        .login-page-wrapper {
            width: 100%;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
            position: relative;
            z-index: 1;
        }

        .login-card {
            background: #ffffff;
            width: 100%;
            max-width: 440px;
            border-radius: 35px;
            padding: 45px 40px;
            box-shadow: 0 20px 60px rgba(45, 60, 100, 0.15);
            display: flex;
            flex-direction: column;
            position: relative;
            overflow: hidden;
            border: 1px solid #f1f5f9;
            animation: scaleUpFade 0.5s cubic-bezier(0.165, 0.84, 0.44, 1) forwards;
        }

        @keyframes scaleUpFade {
            from { opacity: 0; transform: scale(0.95) translateY(10px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }

        .login-header {
            text-align: center;
            margin-bottom: 35px;
        }

        .login-icon-badge {
            width: 65px;
            height: 65px;
            background: #f5f3ff;
            color: #8b5cf6;
            border-radius: 20px;
            display: inline-flex;
            justify-content: center;
            align-items: center;
            font-size: 1.8rem;
            margin-bottom: 16px;
            box-shadow: 0 8px 20px rgba(139, 92, 246, 0.15);
        }

        .login-header h2 {
            font-size: 1.8rem;
            font-weight: 700;
            color: #11142d;
            letter-spacing: -0.5px;
        }

        .login-header p {
            font-size: 0.95rem;
            color: #64748b;
            margin-top: 6px;
        }

        .form-group {
            margin-bottom: 22px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            font-size: 0.9rem;
            font-weight: 600;
            color: #334155;
            padding-left: 4px;
        }

        .input-container {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-container i {
            position: absolute;
            left: 16px;
            color: #8b5cf6;
            font-size: 1.1rem;
        }

        .input-container input {
            width: 100%;
            padding: 14px 16px 14px 45px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            font-size: 1rem;
            color: #0f172a;
            outline: none;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .input-container input:focus {
            background: #ffffff;
            border-color: #8b5cf6;
            box-shadow: 0 0 0 4px rgba(139, 92, 246, 0.1);
        }

        .btn-login {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, #a78bfa 0%, #8b5cf6 100%);
            border: none;
            border-radius: 16px;
            color: white;
            font-size: 1.05rem;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(139, 92, 246, 0.3);
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 25px rgba(139, 92, 246, 0.4);
        }

        .alert-error {
            background: #fef2f2;
            border: 1px solid #fee2e2;
            color: #dc2626;
            padding: 12px 16px;
            border-radius: 14px;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: shake 0.4s ease;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-5px); }
            40%, 80% { transform: translateX(5px); }
        }

        .default-cred-box {
            margin-top: 25px;
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            padding: 14px;
            border-radius: 16px;
            text-align: center;
            font-size: 0.85rem;
            color: #64748b;
        }

        .default-cred-box strong {
            color: #8b5cf6;
        }
    </style>
</head>
<body>
    <div class="login-page-wrapper">
        <div class="login-card">
            <div class="login-header">
                <div class="login-icon-badge">
                    <i class="fas fa-check-double"></i>
                </div>
                <h2>TaskMaster PWA</h2>
                <p>Đăng nhập để đồng bộ tiến độ công việc</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $error; ?></span>
                </div>
            <?php endif; ?>

            <form action="login" method="POST">
                <div class="form-group">
                    <label for="username">Tên đăng nhập</label>
                    <div class="input-container">
                        <i class="fas fa-user"></i>
                        <input type="text" id="username" name="username" placeholder="Nhập tài khoản..." required autocomplete="off">
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Mật khẩu</label>
                    <div class="input-container">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="password" name="password" placeholder="••••••••" required>
                    </div>
                </div>

                <button type="submit" class="btn-login">
                    <span>Đăng nhập hệ thống</span>
                    <i class="fas fa-arrow-right"></i>
                </button>
            </form>

            <div style="margin-top: 20px; text-align: center; font-size: 0.9rem; color: #64748b;">
                Chưa có tài khoản? <a href="register" style="color: #8b5cf6; font-weight: 600; text-decoration: none;">Đăng ký tại đây</a>
            </div>
        </div>
    </div>
</body>
</html>
