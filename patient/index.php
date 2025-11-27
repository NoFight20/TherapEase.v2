<?php

session_name('sess_patient'); session_start();
if (empty($_SESSION['user']) || ($_SESSION['usertype'] ?? '') !== 'p') {
    header('Location: ../login.php'); exit();
}

date_default_timezone_set('Asia/Manila');

// Set today's date
$today = date('Y-m-d');

// Check if the user is logged in and is a patient
if(isset($_SESSION["user"])){
    if(($_SESSION["user"]) == "" || $_SESSION['usertype'] != 'p'){
        header("location: ../login.php");
    } else {
        $useremail = $_SESSION["user"];
    }
} else {
    header("location: ../login.php");
}
include("../connection.php");

/* =========================
   Canonical helpers 
   ========================= */
function canonDate(string $d): string {
    $d = trim($d);
    if ($d === '') return '';
    $dt = DateTime::createFromFormat('Y-m-d', $d) ?: new DateTime($d);
    return $dt->format('Y-m-d');
}

function canonTime(string $t): string {
    $t = trim($t);
    if ($t === '') return '';
    $dt = DateTime::createFromFormat('H:i:s', $t); if ($dt) return $dt->format('H:i');
    $dt = DateTime::createFromFormat('H:i',   $t); if ($dt) return $dt->format('H:i');
    $dt = DateTime::createFromFormat('g:i A', strtoupper($t)); if ($dt) return $dt->format('H:i');
    $dt = new DateTime($t); return $dt->format('H:i');
}


// Retrieve the image URL from Firebase Realtime Database
$imageUrl = $database->getReference('cms/banner')->getValue();

// Retrieve font color from Firebase
$fontColor = '#000000'; 

try {
    $fontColorRef = $database->getReference('settings/fontColor');
    $fontColor = $fontColorRef->getValue() ?: $fontColor;
} catch (Exception $e) {
    echo "<script>console.error('Failed to retrieve font color: " . $e->getMessage() . "');</script>";
}

// Firebase query to get patient data based on email
try {
    $reference = $database
        ->getReference('patients')
        ->orderByChild('email')  
        ->equalTo($useremail)
        ->getSnapshot();

    // Fetch the first result
    $userfetch = $reference->getValue();

    if ($userfetch) {
        // Since Firebase returns an associative array, we take the first item
        foreach($userfetch as $key => $value) {
            $username = $value['fname'] . ' ' . $value['lname'];
        }
    } else {
        // Handle the case where no user is found
        echo "No user found.";
    }

} catch (\Kreait\Firebase\Exception\DatabaseException $e) {
    echo "Error querying the database: " . $e->getMessage();
}

// ----------------- UPCOMING APPOINTMENTS (NEXT 24H) FOR NOTIFICATIONS -----------------
$schedulesRef = $database->getReference('appointment')->orderByChild('email')->equalTo($useremail);
$schedules = $schedulesRef->getValue();

$upcomingAppointments = [];
if ($schedules) {
    $currentTimestamp = time();
    $nextDayTimestamp = $currentTimestamp + (24 * 60 * 60);

    foreach ($schedules as $schedule) {
        if (isset($schedule['scheduledate'], $schedule['scheduletime'])) {
            $scheduleTimestamp = strtotime($schedule['scheduledate'] . ' ' . $schedule['scheduletime']);
            if ($scheduleTimestamp > $currentTimestamp && $scheduleTimestamp <= $nextDayTimestamp) {
                // Fetch doctor details
                $doctorName = 'Unknown';
                $doctorEmail = 'Unknown';
                if (isset($schedule['doctorname'])) {
                    $doctorName = $schedule['doctorname'];
                }
                if (isset($schedule['doctoremail'])) {
                    $doctorEmail = $schedule['doctoremail'];
                }

                // Add to upcoming appointments
                $upcomingAppointments[] = [
                    'date' => $schedule['scheduledate'],
                    'time' => $schedule['scheduletime'],
                    'title' => $schedule['title'],
                    'doctor_name' => $doctorName,
                    'doctor_email' => $doctorEmail
                ];
            }
        }
    }
}

// ----------------- LAB RESULTS (READY / WILL BE READY) -----------------
$labNotifications = [];
$labData = []; // will also be used later for the dashboard table

try {
    $labRef = $database->getReference('laboratory_results')
        ->orderByChild('patient_email')
        ->equalTo($useremail);

    $labData = $labRef->getValue() ?: [];
    $currentDate = date('Y-m-d');

    if ($labData) {
        foreach ($labData as $labId => $lab) {
            $status            = $lab['status']             ?? 'pending';          // pending, processing, ready
            $testType          = $lab['test_type']          ?? 'Laboratory Test';
            $expectedReadyDate = $lab['expected_ready_date'] ?? null;
            $readyTime         = $lab['ready_time']         ?? '';
            $requestingDoctor  = $lab['requesting_doctor']  ?? 'Laboratory';
            $labEmail          = $lab['lab_email']          ?? 'laboratory@example.com';

            // CASE 1: already ready → "ready to pick up"
            if ($status === 'ready') {
                $labNotifications[] = [
                    'date'         => $expectedReadyDate ?: $currentDate,
                    'time'         => $readyTime,
                    'title'        => "Lab Result Ready: {$testType}",
                    'doctor_name'  => $requestingDoctor,
                    'doctor_email' => $labEmail,
                ];
            }
            // CASE 2: not yet ready but with specific date → "will be ready on ..."
            elseif ($expectedReadyDate && $expectedReadyDate >= $currentDate) {
                $labNotifications[] = [
                    'date'         => $expectedReadyDate,
                    'time'         => $readyTime,
                    'title'        => "Lab Result (will be ready): {$testType}",
                    'doctor_name'  => $requestingDoctor,
                    'doctor_email' => $labEmail,
                ];
            }
        }
    }
} catch (Exception $e) {
    // Optional: you can log this error
    // echo "Error fetching lab results: " . $e->getMessage();
}

// ----------------- MERGE NOTIFICATIONS (APPOINTMENTS + LAB RESULTS) -----------------
$allNotifications = array_merge($upcomingAppointments, $labNotifications);

// Only set notifications if they haven't already been shown in this browser session
if (!isset($_SESSION['notifications_shown']) || $_SESSION['notifications_shown'] !== true) {
    $_SESSION['notifications'] = $allNotifications;
    $_SESSION['notifications_shown'] = true;
}

// ----------------- PATIENT PHOTO -----------------
$patientRef = $database->getReference('patients')->orderByChild('email')->equalTo($useremail);
$patientSnapshot = $patientRef->getSnapshot();
$patientData = $patientSnapshot->getValue();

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
        
    <title>Dashboard</title>
    <style>
         .patient-background {
            width: 100%;
            height: 100vh;
            background-size: cover;
            background-repeat: no-repeat;
            background-position: center;
        }
        .dashbord-tables{
            animation: transitionIn-Y-over 0.5s;
        }
        .filter-container{
            animation: transitionIn-Y-bottom  0.5s;
            color: <?php echo $fontColor; ?>
        }
        .sub-table,.anime{
            animation: transitionIn-Y-bottom 0.5s;
        }
        /* Mobile Header */
        .mobile-header {
            display: none;
            background-color: lightgreen; /* Set the background color for the header */
            color: white;
            padding: 15px;
            text-align: center;
            font-size: 18px;
            position: fixed;
            top: 0;
            width: 100%;
            z-index: 1002;
        }
        .popup .close {
            font-size: 30px;
            color: #000;
            text-decoration: none;
        }

        /* Hamburger Menu */
        #hamburger-menu {
            display: none;
            width: 30px;
            height: 30px;
            position: fixed;
            top: 15px;
            left: 15px;
            z-index: 1003;
            cursor: pointer;
            flex-direction: column;
            justify-content: space-between;
            align-items: center;
        }

        #hamburger-menu .bar {
            width: 100%;
            height: 3px;
            background-color: #333;
            transition: all 0.4s ease;
        }

        #hamburger-menu.active .bar:nth-child(1) {
            transform: rotate(-45deg) translate(-5px, 5px);
        }

        #hamburger-menu.active .bar:nth-child(2) {
            opacity: 0;
        }

        #hamburger-menu.active .bar:nth-child(3) {
            transform: rotate(45deg) translate(-5px, -5px);
        }

        /* Responsive Design */
        @media screen and (max-width: 768px) {
            #hamburger-menu {
                display: flex;
            }

            .mobile-header {
                display: block;
            }

            .menu {
                display: none;
                position: fixed;
                left: -250px;
                top: 50px; /* Adjust to account for mobile header */
                width: 250px;
                height: 100%;
                background: lightgreen;
                transition: left 0.3s ease;
                z-index: 1001;
            }

            .menu.active {
                display: block;
                left: 0;
            }

            .dash-body {
                margin-top: 50px; /* Adjust to account for mobile header */
                margin-left: 0;
                transition: margin-left 0.3s ease;
            }

            .menu.active + .dash-body {
                margin-left: 250px;
            }
        }
        .dashboard-items {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 25px;
            border: 1px solid #ccc;
            border-radius: 5px;
            background: white;
            height: 150px;
        }

        .modal {
            display: none; /* Hidden by default */
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.5);
        }

        .modal-content {
            background-color: #fff;
            margin: 15% auto;
            padding: 20px;
            border-radius: 8px;
            width: 80%;
            max-width: 600px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .modal-content h2 {
            font-size: 20px;
            margin-bottom: 15px;
        }

        .modal-content ul {
            list-style-type: none;
            padding: 0;
        }

        .modal-content ul li {
            margin-bottom: 10px;
            font-size: 16px;
        }

        .close {
            float: right;
            font-size: 24px;
            font-weight: bold;
            cursor: pointer;
        }

        #fallbackNotifications {
            max-width: 600px;
            margin: 20px auto;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            font-family: Arial, sans-serif;
        }

        .notification-item {
            margin-bottom: 15px;
            padding: 10px;
            background-color: #fff;
            border: 1px solid #ddd;
            border-radius: 5px;
        }

        .notification-item strong {
            color: #333;
        }
        .menu-btn a {
            display: block;
            text-decoration: none; /* Remove underline from links */
            padding: 1px; /* Add padding to make the area bigger */
            width: 100%; /* Make the link take the full width of the button */
        }

        .menu-btn:hover {
            background-color: #E8F8E8; /* Optional: Hover effect */
        }


.upcoming-table td {
    padding: 18px 14px !important;
    vertical-align: middle;
    font-size: 16px;
    line-height: 1.4;
}

.appt-title {
    font-size: 16px;
    font-weight: 600;
    display: block;
}

.appt-status {
    font-size: 13px;
    color: #777;
    margin-top: 4px;
    display: block;
}

.appt-datetime {
    font-size: 15px;
    font-weight: 600;
}

.appt-num {
    font-size: 26px;
    font-weight: 700;
    text-align: center;
}

    </style>
</head>
<body>

<div id="fallbackNotifications" style="display: none; padding: 10px; border: 1px solid #ccc; background-color: #f9f9f9; border-radius: 5px; margin-top: 20px;">
    <!-- Notifications will appear here if browser notifications are blocked -->
</div>

<!-- Mobile Header -->
<div class="mobile-header"></div>

<!-- Hamburger Menu -->
<div id="hamburger-menu">
    <div class="bar"></div>
    <div class="bar"></div>
    <div class="bar"></div>
</div>
<div class="container">
    <div class="menu">
        <table class="menu-container" border="0">
            <tr>
                <td style="padding:10px" colspan="2">
                    <table border="0" class="profile-container">
                        <tr>
                            <td width="30%" style="padding-left:20px" >
                                <img src="<?php echo htmlspecialchars($photo); ?>" alt="Profile Picture" width="100%" style="border-radius:50%">
                            </td>
                            <td style="padding:0px;margin:0px;">
                                <p class="profile-title"><?php echo substr($username,0,100)  ?></p>
                                <p class="profile-subtitle"><?php echo substr($useremail,0,50)  ?></p>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2">
                                <a href="../logout.php" ><input type="button" value="Log out" class="logout-btn btn-primary-soft btn"></a>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr class="menu-row">
                <td class="menu-btn menu-active">
                    <a href="index.php" class="non-style-link-menu non-style-link-menu-active">
                        <p class="menu-text">Dashboard</p>
                    </a>
                </td>
            </tr>
            <tr class="menu-row">
                <td class="menu-btn ">
                    <a href="doctors.php" class="non-style-link-menu">
                        <p class="menu-text">All Doctors</p>
                    </a>
                </td>
            </tr>
            <tr class="menu-row">
                <td class="menu-btn ">
                    <a href="appointment.php" class="non-style-link-menu">
                        <p class="menu-text">My Appointments</p>
                    </a>
                </td>
            </tr>
            <tr class="menu-row">
                <td class="menu-btn ">
                    <a href="settings.php" class="non-style-link-menu">
                        <p class="menu-text">Settings</p>
                    </a>
                </td>
            </tr>
        </table>
    </div>
    <div class="dash-body" style="margin-top: 15px">
        <table border="0" width="100%" style=" border-spacing: 0;margin:0;padding:0;" >
            <tr>
                <td colspan="1" class="nav-bar" >
                    <p style="font-size: 23px;padding-left:12px;font-weight: 600;margin-left:20px;">Home</p>
                </td>
                <td width="25%">
                </td>
                <td width="15%">
                    <p style="font-size: 14px;color: rgb(119, 119, 119);padding: 0;margin: 0;text-align: right;">
                        Today's Date
                    </p>
                    <p class="heading-sub12" style="padding: 0;margin: 0;">
                        <?php echo $today; ?>
                    </p>
                </td>
                <td width="10%">
                    <button  class="btn-label"  style="display: flex;justify-content: center;align-items: center;">
                        <img src="../img/calendar.svg" width="100%">
                    </button>
                </td>
            </tr>
            <tr>
                <td colspan="4" >
                    <center>
                        <table class="filter-container" style="border: none; width: 95%; background-image: url('<?php echo $imageUrl; ?>'); background-size: cover; padding: 20px;" border="0">
                            <tr>
                                <td>
                                    <h3>Welcome!</h3>
                                    <h1><?php echo $username  ?>.</h1>
                                    <p>Haven't any idea about doctors? no problem let's jumping to 
                                        <a href="doctors.php" class="non-style-link"><b>"All Doctors"</b></a> section or 
                                        <a href="appointment.php" class="non-style-link"><b>"Sessions"</b> </a><br>
                                        Track your past and future appointments history.<br>Also find out the expected arrival time of your doctor or medical consultant.<br><br>
                                    </p>
                                    <br><br>
                                </td>
                            </tr>
                        </table>
                    </center>
                </td>
            </tr>
            <tr>
                <td colspan="4">
                    <table border="0" width="100%">
                        <tr>
                            <td width="50%">
                                <center>
                                    <table class="filter-container" style="border: none;" border="0">
                                        <tr>
                                            <td colspan="4">
                                                <p style="font-size: 20px;font-weight:600;padding-left: 12px;">Status</p>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="width: 25%;">
                                                <div  class="dashboard-items"  style="padding:20px;margin:auto;width:95%;display: flex">
                                                    <div>
                                                        <div class="h1-dashboard">
                                                            <?php   
                                                            // Reference to the doctors path
                                                            $doctorsRef = $database->getReference('doctor');
                                                            $doctorSnapshot = $doctorsRef->getSnapshot();

                                                            // Get the value and count the number of doctors
                                                            $doctorData = $doctorSnapshot->getValue();

                                                            if ($doctorData) {
                                                                // Count the number of doctors
                                                                $numDoctors = count($doctorData);
                                                                echo $numDoctors;
                                                            } else {
                                                                echo "No doctors";
                                                            } 
                                                            ?>
                                                        </div><br>
                                                        <div class="h3-dashboard">
                                                            All Doctors &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
                                                        </div>
                                                    </div>
                                                    <div class="btn-icon-back dashboard-icons" style="background-image: url('../img/icons/doctors-hover.svg');"></div>
                                                </div>
                                            </td>

                                            <td style="width: 25%;">
                                                <div  class="dashboard-items"  style="padding:20px;margin:auto;width:95%;display: flex;padding-top:21px;padding-bottom:21px;">
                                                    <div>
                                                        <div class="h1-dashboard">
                                                            <?php               
                                                            if ($useremail) {
                                                                // Reference to the schedule path
                                                                $scheduleRef = $database->getReference('schedule');
                                                                $scheduleData = $scheduleRef->getValue();
                                                            
                                                                if ($scheduleData) {
                                                                    // Filter schedules for the logged-in user and today's date
                                                                    $userSchedules = array_filter($scheduleData, function ($schedule) use ($useremail, $today) {
                                                                        return isset($schedule['email'], $schedule['scheduledate']) &&
                                                                               $schedule['email'] === $useremail &&
                                                                               $schedule['scheduledate'] === $today;
                                                                    });
                                                            
                                                                    // Count the number of schedules for the user today
                                                                    $numSchedules = count($userSchedules);
                                                            
                                                                    echo $numSchedules;
                                                                } else {
                                                                    echo "No Appointment";
                                                                }
                                                            } else {
                                                                echo "User not logged in.";
                                                            }
                                                            ?>
                                                        </div><br>
                                                        <div class="h3-dashboard" style="font-size: 15px">
                                                            Today Sessions
                                                        </div>
                                                    </div>
                                                    <div class="btn-icon-back dashboard-icons" style="background-image: url('../img/icons/session-iceblue.svg');"></div>
                                                </div>
                                            </td>
                                        </tr>
                                    </table>
                                </center>
                            </td>
                            <td>
                                <p style="font-size: 20px;font-weight:600;padding-left: 40px;" class="anime">Your Upcoming Booking</p>
                                <center>
                                    <div class="abc scroll" style="height: 250px;padding: 0;margin: 0;">
                                        <table width="85%" class="sub-table scrolldown" border="0" >
                                            <thead>
                                                <tr>
                                                    <th class="table-headin">Appointment Number</th>
                                                    <th class="table-headin"> Session Title</th>
                                                    <th class="table-headin">Doctor</th>
                                                    <th class="table-headin">Sheduled Date & Time</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                           <?php
// ------------------ UPCOMING BOOKINGS TABLE (PENDING + CONFIRMED) ------------------

// 1) Prefer new node "appointments" (plural), fallback to old "appointment" (singular)
$appointmentsData = [];
try {
    $appointmentsData = $database->getReference('appointments')->getValue() ?: [];
} catch (Throwable $e) {
    $appointmentsData = [];
}

if (empty($appointmentsData)) {
    try {
        $appointmentsData = $database->getReference('appointment')->getValue() ?: [];
    } catch (Throwable $e) {
        $appointmentsData = [];
    }
}

// 2) Load doctors map once (for resolving doctor name)
$doctorsMap = [];
try {
    $doctorsMap = $database->getReference('doctor')->getValue() ?: [];
} catch (Throwable $e) {
    $doctorsMap = [];
}

$results = [];
$nowTs   = time();

if (!empty($appointmentsData) && is_array($appointmentsData)) {
    foreach ($appointmentsData as $appointmentId => $appointment) {

        // ---- match this patient (new + old field names) ----
        $emailField = strtolower(trim($appointment['patientEmail'] ?? ($appointment['email'] ?? '')));
        if ($emailField !== strtolower($useremail)) continue;

        // ---- only pending/confirmed ----
        $status = strtolower(trim($appointment['status'] ?? 'pending'));
        if (!in_array($status, ['pending', 'confirmed'], true)) continue;

        // ---- date fields (new + old) ----
        $scheduledDate = trim($appointment['date'] ?? ($appointment['scheduledate'] ?? ''));
        if ($scheduledDate === '') continue;

        // ---- time fields (new range + old single time) ----
        $startTime = trim($appointment['start_time'] ?? ($appointment['scheduletime'] ?? ($appointment['time'] ?? '')));
        $endTime   = trim($appointment['end_time']   ?? ($appointment['scheduletime'] ?? ($appointment['time'] ?? '')));

        if ($startTime === '') continue;
        if ($endTime === '') $endTime = $startTime;

        // ---- show only upcoming (today onward) ----
        $apptTs = strtotime($scheduledDate . ' ' . $startTime);
        if ($apptTs < $nowTs) continue;

        // ---- doctor name resolving ----
        $doctorName = $appointment['doctorname'] ?? $appointment['doctor_name'] ?? '';
        if ($doctorName === '') {
            $docId = $appointment['doctorId'] ?? ($appointment['docid'] ?? '');
            if ($docId !== '' && isset($doctorsMap[$docId]['name'])) {
                $doctorName = $doctorsMap[$docId]['name'];
            } else {
                $doctorName = 'Unknown Doctor';
            }
        }

        $title  = $appointment['title'] ?? 'Consultation';
        $apponum= $appointment['apponum'] ?? $appointment['queueNumber'] ?? '';

        $results[] = [
            'apponum' => $apponum,
            'title'   => $title,
            'doctor'  => $doctorName,
            'date'    => $scheduledDate,
            'start'   => canonTime($startTime),
            'end'     => canonTime($endTime),
            'status'  => ucfirst($status),
            'ts'      => $apptTs,
        ];
    }
}

// sort by soonest first
usort($results, fn($a,$b) => $a['ts'] <=> $b['ts']);

// Display results
if (empty($results)) {
    echo '<tr>
            <td colspan="4">
                <br><br><br><br>
                <center>
                    <img src="../img/notfound.svg" width="25%">
                    <br>
                    <p class="heading-main12" style="margin-left: 45px;font-size:20px;color:rgb(49, 49, 49)">
                        Nothing to show here!
                    </p>
                    <a class="non-style-link" href="doctors.php">
                        <button class="login-btn btn-primary-soft btn" style="display: flex;justify-content: center;align-items: center;margin-left:20px;">
                            &nbsp; View Doctors Schedule &nbsp;
                        </button>
                    </a>
                </center>
                <br><br><br><br>
            </td>
        </tr>';
} else {
    foreach ($results as $row) {
        $timeRange = $row['start'] . ' - ' . $row['end'];

        echo '<tr class="upcoming-table">
        <td class="appt-num">' . htmlspecialchars($row["apponum"]) . '</td>

        <td>
            <span class="appt-title">' . htmlspecialchars($row["title"]) . '</span>
            <span class="appt-status">(' . htmlspecialchars($row["status"]) . ')</span>
        </td>

        <td>' . htmlspecialchars($row["doctor"]) . '</td>

        <td class="appt-datetime" style="text-align:center;">
            ' . htmlspecialchars($row["date"]) . '<br>
            ' . htmlspecialchars($timeRange) . '
        </td>
      </tr>';

    }
}
?>

                                            </tbody>
                                        </table>
                                    </div>
                                </center>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <!-- LABORATORY RESULTS SECTION -->
            <tr>
                <td colspan="4">
                    <p style="font-size: 20px;font-weight:600;padding-left: 40px;" class="anime">
                        Laboratory Results
                    </p>
                    <center>
                        <div class="abc scroll" style="height: 250px;padding: 0;margin: 0;">
                            <table width="85%" class="sub-table scrolldown" border="0">
                                <thead>
                                    <tr>
                                        <th class="table-headin">Test</th>
                                        <th class="table-headin">Status</th>
                                        <th class="table-headin">Ready / Expected Date</th>
                                        <th class="table-headin">Requested By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php
                                if (!empty($labData)) {
                                    foreach ($labData as $lab) {
                                        $testType          = $lab['test_type']          ?? 'Laboratory Test';
                                        $status            = $lab['status']             ?? 'pending';
                                        $expectedReadyDate = $lab['expected_ready_date'] ?? 'N/A';
                                        $readyTime         = $lab['ready_time']         ?? '';
                                        $requestingDoctor  = $lab['requesting_doctor']  ?? 'Laboratory';

                                        // Human-readable status
                                        if ($status === 'ready') {
                                            $statusText = 'Ready to pick up';
                                        } elseif ($status === 'processing') {
                                            $statusText = 'Processing';
                                        } elseif ($status === 'pending') {
                                            $statusText = 'Pending';
                                        } else {
                                            $statusText = ucfirst($status);
                                        }

                                        echo '<tr>';
                                        echo '<td>'.htmlspecialchars($testType).'</td>';
                                        echo '<td>'.htmlspecialchars($statusText).'</td>';
                                        echo '<td>'.htmlspecialchars($expectedReadyDate.' '.$readyTime).'</td>';
                                        echo '<td>'.htmlspecialchars($requestingDoctor).'</td>';
                                        echo '</tr>';
                                    }
                                } else {
                                    echo '<tr>
                                            <td colspan="4" style="text-align:center;padding:20px;">
                                                No laboratory results yet.
                                            </td>
                                          </tr>';
                                }
                                ?>
                                </tbody>
                            </table>
                        </div>
                    </center>
                </td>
            </tr>
        </table>
    </div>
		
    <script>
    const hamburgerMenu = document.getElementById('hamburger-menu');
    const menu = document.querySelector('.menu');
    const dashBody = document.querySelector('.dash-body');

    hamburgerMenu.addEventListener('click', () => {
        hamburgerMenu.classList.toggle('active');
        menu.classList.toggle('active');
        dashBody.classList.toggle('active');
    });

    document.addEventListener('DOMContentLoaded', () => {
        // Get notifications from PHP session
        const notifications = <?php echo json_encode($_SESSION['notifications'] ?? []); ?>;

        if (Array.isArray(notifications) && notifications.length > 0) {
            if (sessionStorage.getItem('notificationsShown') !== 'true') {
                // Request notification permission
                if (Notification.permission === 'default') {
                    Notification.requestPermission()
                        .then((permission) => {
                            if (permission === 'granted') {
                                displayNotifications(notifications);
                            }
                            // if 'denied' or anything else → do nothing, no fallback
                        })
                        .catch((error) => {
                            console.error('Error requesting notification permission:', error);
                            // do nothing on error as well
                        });
                } else if (Notification.permission === 'granted') {
                    displayNotifications(notifications);
                } else {
                    // Notification.permission === 'denied' → do nothing, no fallback
                }

                // Mark notifications as shown in sessionStorage
                sessionStorage.setItem('notificationsShown', 'true');
            }
        } else {
            console.log('No notifications to display.');
        }
    });

    /**
     * Function to display browser notifications
     */
    function displayNotifications(notifications) {
        notifications.forEach((notification) => {
            const title = `Upcoming Appointment: ${notification.title}`;
            const options = {
                body: `
Date: ${notification.date}
Time: ${notification.time}
Doctor: ${notification.doctor_name}
Email: ${notification.doctor_email}
                `,
                icon: '../img/notification-icon.png',
            };

            // Show the notification
            new Notification(title, options);
        });
    }

</script>

</div>
</body>
</html>
