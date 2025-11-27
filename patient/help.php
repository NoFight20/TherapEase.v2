<?php
session_name('sess_patient'); session_start();
if (isset($_SESSION["user"])) {
    if (empty($_SESSION["user"]) || $_SESSION['usertype'] != 'p') {
        header("location: ../login.php");
        exit();
    } else {
        $useremail = $_SESSION["user"];
    }
} else {
    header("location: ../login.php");
    exit();
}

// Import database
include("../connection.php");

// If the form is submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $issue_type = htmlspecialchars($_POST["issue_type"]);
    $description = htmlspecialchars($_POST["description"]);

    // Save the problem report to Firebase
    $reportData = [
        "user_email" => $useremail,
        "issue_type" => $issue_type,
        "description" => $description,
        "date_reported" => date("Y-m-d H:i:s"),
    ];

    // Check if "support_reports" node exists, create it if not
    $supportReportsNode = $database->getReference("support_reports");
    if (!$supportReportsNode->getSnapshot()->exists()) {
        $supportReportsNode->set([]);
    }

    $supportReportsNode->push($reportData);

    // Redirect with a success message
    header("location: help.php?success=1");
    exit();
}

// Fetch recent reports
$supportReportsRef = $database->getReference("support_reports")->orderByChild("user_email")->equalTo($useremail);
$supportReportsSnapshot = $supportReportsRef->getSnapshot();
$supportReports = $supportReportsSnapshot->exists() ? $supportReportsSnapshot->getValue() : [];

// Fetch patient data
$patientRef = $database->getReference('patients')->orderByChild('email')->equalTo($useremail);
$patientSnapshot = $patientRef->getSnapshot();
$patientData = $patientSnapshot->getValue();

if ($patientData) {
    $patientRecord = array_values($patientData)[0]; // Get the first record
    $fname = $patientRecord['fname'] ?? '';
    $lname = $patientRecord['lname'] ?? '';
    $email = $patientRecord['email'] ?? '';
} else {
    echo "No patient data found.";
    exit();
}

$photo = '../img/user.png'; // Default image
if ($patientData) {
    $patient = reset($patientData); // Get the first patient record
    if (!empty($patient['photo'])) {
        $photo = $patient['photo']; // Use the photo from Firebase
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/animations.css">  
    <link rel="stylesheet" href="../css/main.css">  
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="../css/hamburger.css">
    <title>Help Support</title>
    <style>
        .dashbord-tables {
            animation: transitionIn-Y-over 0.5s;
        }
        .filter-container {
            animation: transitionIn-X 0.5s;
        }
        .sub-table {
            animation: transitionIn-Y-bottom 0.5s;
        }
        .dash-body {
            background: #fff;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        form {
            margin-top: 20px;
        }
        fieldset {
            border: none;
            padding: 10px 0;
        }
        legend {
            font-size: 18px;
            color: #4CAF50;
            font-weight: bold;
            margin-bottom: 10px;
        }
        label {
            font-weight: bold;
            color: #555;
            margin-bottom: 5px;
            display: block;
        }
        textarea,
        select {
            width: 100%;
            padding: 10px;
            margin-bottom: 20px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
        }
        textarea:focus,
        select:focus {
            border-color: #4CAF50;
            outline: none;
        }
        .btn-primary {
            background-color: #4CAF50;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }
        .btn-primary:hover {
            background-color: #45a049;
        }
        .faq-section {
            margin-top: 40px;
        }
        .faq-question {
            font-weight: bold;
            color: #333;
            cursor: pointer;
            margin-bottom: 10px;
        }
        .faq-answer {
            display: none;
            margin-bottom: 20px;
            color: #555;
        }
        .reports-section {
            margin-top: 40px;
        }
        .report-item {
            border-bottom: 1px solid #ddd;
            padding: 10px 0;
        }
        .report-item:last-child {
            border-bottom: none;
        }
        .report-item h4 {
            font-size: 16px;
            color: #4CAF50;
            margin: 0;
        }
        .report-item p {
            margin: 5px 0;
            font-size: 14px;
            color: #555;
        }
    </style>
    <script>
        function toggleAnswer(id) {
            const answer = document.getElementById(id);
            answer.style.display = answer.style.display === 'none' || answer.style.display === '' ? 'block' : 'none';
        }
    </script>
</head>
<body>
    <?php if (isset($_GET['success']) && $_GET['success'] == 1): ?>
        <script>
            alert("Your problem has been reported successfully!");
        </script>
    <?php endif; ?>
    <div class="container">
        <div class="menu">
            <table class="menu-container" border="0">
                <tr>
                    <td style="padding:10px" colspan="2">
                        <table border="0" class="profile-container">
                            <tr>
                                <td width="30%" style="padding-left:20px">
                                    <img src="<?php echo htmlspecialchars($photo); ?>" alt="Profile Picture" width="100%" style="border-radius:50%">
                                </td>
                                <td style="padding:0px;margin:0px;">
                                    <p class="profile-title"><?php echo substr($fname, 0, 100) ?></p>
                                    <p class="profile-subtitle"><?php echo substr($email, 0, 22) ?></p>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="2">
                                    <a href="../logout.php"><input type="button" value="Log out" class="logout-btn btn-primary-soft btn"></a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr class="menu-row">
                    <td class="menu-btn">
                        <a href="index.php" class="non-style-link-menu">
                            <p class="menu-text">Dashboard</p>
                        </a>
                    </td>
                </tr>
                <tr class="menu-row">
                    <td class="menu-btn">
                        <a href="doctors.php" class="non-style-link-menu ">
                            <p class="menu-text">All Doctors</p>
                        </a>
                    </td>
                </tr>
                <tr class="menu-row">
                    <td class="menu-btn">
                        <a href="appointment.php" class="non-style-link-menu">
                            <p class="menu-text">My Appointments</p>
                        </a>
                    </td>
                </tr>
                <tr class="menu-row">
                    <td class="menu-btn menu-active">
                        <a href="settings.php" class="non-style-link-menu non-style-link-menu-active">
                            <p class="menu-text">Settings</p>
                        </a>
                    </td>
                </tr>
            </table>
        </div>

        <div class="dash-body" style="margin-top: 15px">
            <table border="0" width="100%" style="border-spacing: 0; margin: 0; padding: 0;">
                <tr>
                    <td width="13%">
                        <a href="settings.php"><button class="login-btn btn-primary-soft btn btn-icon-back" style="padding-top:11px; padding-bottom:11px; margin-left:20px; width:125px"><font class="tn-in-text">Back</font></button></a>
                    </td>
                    <td>
                        <p style="font-size: 23px; padding-left:12px; font-weight: 600;">Help & Support</p>
                    </td>
                    <td width="15%" style="text-align: right;">
                        <p style="font-size: 14px; color: rgb(119, 119, 119); padding: 0; margin: 0;">Today's Date</p>
                        <p class="heading-sub12" style="padding: 0; margin: 0;">
                            <?php
                            date_default_timezone_set('Asia/Manila');
                            echo date('Y-m-d');
                            ?>
                        </p>
                    </td>
                    <td width="10%">
                        <button class="btn-label" style="display: flex; justify-content: center; align-items: center;"><img src="../img/calendar.svg" width="100%"></button>
                    </td>
                </tr>
            </table>
            
            <form action="help.php" method="POST">
                <fieldset>
                    <legend>Report a Problem</legend>
                    <label for="issue_type">Issue Type:</label>
                    <select id="issue_type" name="issue_type" required>
                        <option value="">Select an issue type</option>
                        <option value="Login Issues">Login Issues</option>
                        <option value="Bug">Bug</option>
                        <option value="Feature Request">Feature Request</option>
                        <option value="Other">Other</option>
                    </select>

                    <label for="description">Description:</label>
                    <textarea id="description" name="description" rows="5" placeholder="Describe the issue..." required></textarea>
                </fieldset>
                <button type="submit" class="btn-primary">Submit Report</button>
            </form>

            <div class="faq-section">
                <h3>Frequently Asked Questions</h3>
                <div>
                    <p class="faq-question" onclick="toggleAnswer('faq1')">How can I reset my password?</p>
                    <p class="faq-answer" id="faq1">To reset your password, submit a ticket with "Login Issues" and wait for the confirmation email from the IT. Follow the instructions sent to your email.</p>

                    <p class="faq-question" onclick="toggleAnswer('faq2')">What should I do if the app crashes?</p>
                    <p class="faq-answer" id="faq2">If the app crashes, try restarting it. If the issue persists, report the problem here with details.</p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
