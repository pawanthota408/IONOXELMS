 <!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Maintenance | Ionoxe LMS</title>
    <style>
        body {
            margin: 0;
            font-family: "Poppins", sans-serif;
            background: #F8F9FA;
            color: #333;
            text-align: center;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 600px;
        }
        h1 {
            font-size: 72px;
            margin: 0;
            color: #4A4A4A;
        }
        p {
            font-size: 18px;
            margin: 10px 0 20px 0;
        }
        .icon {
            font-size: 100px;
            color: #5C8FF6;
            margin-bottom: 15px;
        }
        .loader {
            margin: 30px auto;
            border: 6px solid #f3f3f3;
            border-top: 6px solid #5C8FF6;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg);}
            100% { transform: rotate(360deg);}
        }
        .btn {
            display: inline-block;
            padding: 12px 20px;
            color: #fff;
            background: #5C8FF6;
            text-decoration: none;
            border-radius: 5px;
            font-size: 16px;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="icon">🛠️</div>
        <h1>We'll Be Back Soon!</h1>
        <p>Sorry for the inconvenience. We’re performing some maintenance at the moment. <br>
           We’ll be back online shortly!</p>

        <div class="loader"></div>

        <a class="btn" href="/">Go to Home</a>
        <p style="font-size:14px; color:#777; margin-top: 15px;">
            Need help? Contact support@ionoxe.com
        </p>
    </div>
</body>
</html>