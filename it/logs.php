<?php
session_name('sess_it'); 
session_start();

if(isset($_SESSION["user"])){
    if(($_SESSION["user"]) == "" || $_SESSION['usertype'] != 'it'){
        header("location: ../login.php");
    } else {
        $useremail = $_SESSION["user"];
    }
} else {
    header("location: ../login.php");
}

include("../connection.php");

try {
    $reference = $database
        ->getReference('it')
        ->orderByChild('email')  
        ->equalTo($useremail)
        ->getSnapshot();
    $userfetch = $reference->getValue();

    if ($userfetch) {
        foreach($userfetch as $key => $value) {
            $username = $value['name']; 
        }
    } else {
        echo "No user found.";
    }
} catch (\Kreait\Firebase\Exception\DatabaseException $e) {
    echo "Error querying the database: " . $e->getMessage();
}

$searchQuery = isset($_GET['search']) ? trim($_GET['search']) : ''; 
$loginAttemptRows = ''; 


$logs = $database->getReference('logs')->getValue();


$logsCount = is_array($logs) ? count($logs) : 0;


$searchQuery = isset($_GET['search']) ? trim($_GET['search']) : '';

if ($logs) {
    $filteredLogs = [];

    // Filter logs if a search query is provided
    if (!empty($searchQuery)) {
        foreach ($logs as $logId => $logData) {
            $email     = isset($logData['email']) ? $logData['email'] : 'Unknown';
            $status    = isset($logData['status']) ? ucfirst($logData['status']) : 'Unknown';
            $timestamp = isset($logData['timestamp']) ? $logData['timestamp'] : 'Unknown';
            $datestamp = isset($logData['datestamp']) ? $logData['datestamp'] : 'Unknown';

            if (
                stripos($email, $searchQuery) !== false ||
                stripos($status, $searchQuery) !== false ||
                stripos($timestamp, $searchQuery) !== false ||
                stripos($datestamp, $searchQuery) !== false
            ) {
                $filteredLogs[$logId] = $logData;
            }
        }
    } else {
        $filteredLogs = $logs; 
    }


    if (!empty($filteredLogs)) {
        uasort($filteredLogs, function($a, $b) {
            $dateA = isset($a['datestamp']) ? $a['datestamp'] : '';
            $dateB = isset($b['datestamp']) ? $b['datestamp'] : '';
            return strcmp($dateA, $dateB);  
        });
    }

    $loginAttemptRows = '';
    $csvData = [];

    // Generate table rows from filtered logs
    foreach ($filteredLogs as $logId => $logData) {
        $email     = isset($logData['email']) ? $logData['email'] : 'Unknown';
        $status    = isset($logData['status']) ? ucfirst($logData['status']) : 'Unknown';
        $timestamp = isset($logData['timestamp']) ? $logData['timestamp'] : 'Unknown';
        $datestamp = isset($logData['datestamp']) ? $logData['datestamp'] : 'Unknown';

        // Build a row for the table
        $loginAttemptRows .= "<tr style='text-align: center; vertical-align: middle;'>
                                <td style='padding: 13px; border-bottom: 1px solid #ddd;'>$datestamp</td>
                                <td style='padding: 13px; border-bottom: 1px solid #ddd;'>$timestamp</td>
                                <td style='padding: 13px; border-bottom: 1px solid #ddd;'>$status</td>
                                <td style='padding: 13px; border-bottom: 1px solid #ddd;'>$email</td>
                              </tr>";

        $csvData[] = [$datestamp, $timestamp, $status, $email];
    }

    if (empty($filteredLogs)) {
        $loginAttemptRows = '<tr><td colspan="4"><center>No matching logs found.</center></td></tr>';
    }
} else {
    $loginAttemptRows = '<tr><td colspan="4"><center>No logs available.</center></td></tr>';
}


function generateCSV($data)
{
    $output = fopen("php://output", "w");
    fputcsv($output, ["Date", "Time", "Status", "Email"]);
    foreach ($data as $row) {
        fputcsv($output, $row);
    }
    fclose($output);
}

if (isset($_GET['download']) && $_GET['download'] === 'true') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="logs.csv"');
    generateCSV($csvData);
    exit;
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

    <title>Logs</title>
    <style>
        .popup {
            animation: transitionIn-Y-bottom 0.5s;
        }
        .sub-table {
            animation: transitionIn-Y-bottom 0.5s;
        }
        .popup .close {
            font-size: 30px;
            color: #000;
            text-decoration: none;
        }
        .overlay {
            display: none;
            position: fixed;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 1000;
        }
        .overlay .popup {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: #fff;
            padding: 20px;
            border-radius: 8px;
        }

        /* Mobile Header */
        .mobile-header {
            display: none;
            background-color: lightgreen;
            color: white;
            padding: 15px;
            text-align: center;
            font-size: 18px;
            position: fixed;
            top: 0;
            width: 100%;
            z-index: 1002;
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
                top: 50px;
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
                margin-top: 50px;
                margin-left: 0;
                transition: margin-left 0.3s ease;
            }
            .menu.active+.dash-body {
                margin-left: 250px;
            }
            }
            .menu-btn a {
                display: block;
                text-decoration: none; 
                padding: 1px; 
                width: 100%; 
            }
            .menu-btn:hover {
                background-color: #E8F8E8;
            }
        </style>
</head>

<body>
    <!-- Mobile Header -->
    <div class="mobile-header">Doctors</div>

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
                    <td style="padding: 10px" colspan="2">
                        <table border="0" class="profile-container">
                            <tr>
                                <td width="30%" style="padding-left:20px" >
                                <p class="profile-title"><?php echo substr($username,0,50) ?></p>
                                <p class="profile-subtitle"><?php echo substr($useremail,0,50)  ?></p>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="2">
                                    <a href="../logout.php"><input type="button" value="Log out"
                                            class="logout-btn btn-primary-soft btn"></a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr class="menu-row">
                        <td class="menu-btn">
                            <a href="dashboard.php" class="non-style-link-menu">
                                <p class="menu-text">Dashboard</p>
                            </a>
                        </td>
                    </tr>
                    <tr class="menu-row">
                        <td class="menu-btn menu-active">
                            <a href="logs.php"class="non-style-link-menu non-style-link-menu-active">
                                <p class="menu-text">Logs</p>
                            </a>
                        </td>
                    </tr>
                    <tr class="menu-row">
                        <td class="menu-btn ">
                            <a href="clients.php" class="non-style-link-menu">
                                <p class="menu-text">Accounts</p>
                            </a>
                        </td>
                    </tr>
                    <tr class="menu-row">
                        <td class="menu-btn ">
                            <a href="cms.php" class="non-style-link-menu">
                                <p class="menu-text">CMS</p>
                            </a>
                        </td>
                    </tr>
            </table>
        </div>
        <div class="dash-body" style="margin-top: 15px">
            <table border="0" width="100%" style="border-spacing: 0; margin: 0; padding: 0; margin-top: 25px;">
                <tr>
                    
                    <td>
                        <form action="" method="GET" class="header-search">
                            <input type="search" name="search" class="input-text header-searchbar" placeholder="Search Logs" list="logs">&nbsp;&nbsp;
                            <?php
                            echo '</datalist>';
                            ?>
                            <input type="Submit" value="Search" class="login-btn btn-primary btn" style="padding-left: 25px;padding-right: 25px;padding-top: 10px;padding-bottom: 10px;">
                        </form>
                    </td>
                    <td width="15%">
                        <p style="font-size: 14px; color: rgb(119, 119, 119); padding: 0; margin: 0; text-align: right;">
                            Today's Date
                        </p>
                        <p class="heading-sub12" style="padding: 0; margin: 0;">
                            <?php
                            date_default_timezone_set('Asia/Kolkata');
                            $today = date('Y-m-d');
                            echo $today;
                            ?>
                        </p>
                    </td>
                    <td width="10%">
                        <button class="btn-label"
                            style="display: flex; justify-content: center; align-items: center;">
                            <img src="../img/calendar.svg" width="100%">
                        </button>
                    </td>
                </tr>
                <td colspan="2" style="padding-top:30px;">
                    <p class="heading-main12" style="margin-left: 45px;font-size:20px;color:rgb(49, 49, 49)">Logs (<?php echo $logsCount;?>)</p>
                </td>

                <tr>
                    <td colspan="4">
                        <center>
                            <div class="abc scroll" style="margin-top: 60px;">
                                <table width="70%" class="sub-table scrolldown" border="0" >
                                
                                    <thead>
                                    <tr>
                                    </tr>
                                        <tr>
                                            <th class="table-headin">
                                                Date
                                            </th> 
                                            <th class="table-headin">
                                                Time
                                            </th>
                                            <th class="table-headin">
                                                Status
                                            </th>
                                            <th class="table-headin">
                                                Email
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php echo $loginAttemptRows; ?>
                                    </tbody>
                                </table>
                            
                            </div> 
                            <!-- Download Button -->
                                <div style="margin-top: 20px;">
                                    <button onclick="downloadCSV()" class="btn-primary-soft btn">Download Report</button>
                                </div>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <script>
    function downloadCSV() {
            window.location.href = "?download=true";
        }


    </script>
</body>

</html>
