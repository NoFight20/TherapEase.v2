<?php

session_name('sess_it'); 
session_start();

    if(isset($_SESSION["user"])){
        if(($_SESSION["user"])=="" || $_SESSION['usertype']!='it'){
            header("location: ../login.php");
        }else{
            $useremail=$_SESSION["user"];
        }

    }else{
        header("location: ../login.php");
    }

    //import database
    include("../connection.php");
    
    try {
        $reference = $database
            ->getReference('it')
            ->orderByChild('email')  
            ->equalTo($useremail)
            ->getSnapshot();

        // Fetch the first result
        $userfetch = $reference->getValue();

        if ($userfetch) {
            // Since Firebase returns an associative array, we take the first item
            foreach($userfetch as $key => $value) {
                $username = $value['name'];
            }
        } else {
            // Handle the case where no user is found
            echo "No user found.";
        }

    } catch (\Kreait\Firebase\Exception\DatabaseException $e) {
        echo "Error querying the database: " . $e->getMessage();
    }

// Get the current date and calculate the next 7 days
$currentDate = new DateTime();
$next7Days = [];
for ($i = 0; $i < 7; $i++) {
    $next7Days[$currentDate->format('Y-m-d')] = 0; // Initialize count for each day
    $currentDate->modify('+1 day');
}

// Fetch data from Firebase
$patientsRef = $database->getReference('patients')->getValue();
$secretariesRef = $database->getReference('admin')->getValue();
$doctorsRef = $database->getReference('doctor')->getValue();
$specialtiesRef = $database->getReference('specialties')->getValue();
$appointmentsRef = $database->getReference('appointment')->getValue();

// Map specialty IDs to names
$specialties = [];
if (!empty($specialtiesRef)) {
    foreach ($specialtiesRef as $id => $specialty) {
        $specialties[$id] = $specialty['sname'] ?? 'Unknown Specialty';
    }
}

// Process patients by city
$patientsByCity = [];
if (!empty($patientsRef)) {
    foreach ($patientsRef as $patient) {
        $city = $patient['city'] ?? 'Unknown';
        $patientsByCity[$city] = ($patientsByCity[$city] ?? 0) + 1;
    }
}

// Process secretaries by specialty
$secretariesBySpecialty = [];
if (!empty($secretariesRef)) {
    foreach ($secretariesRef as $secretary) {
        $specialtyId = $secretary['specialty'] ?? 'Unknown';
        $specialtyName = $specialties[$specialtyId] ?? 'Unknown Specialty';
        $secretariesBySpecialty[$specialtyName] = ($secretariesBySpecialty[$specialtyName] ?? 0) + 1;
    }
}

$doctorsBySpecialty = [];
if (!empty($doctorsRef)) {
    foreach ($doctorsRef as $doctor) {
        $specialtyName = isset($doctor['sname']) ? $doctor['sname'] : 'Unknown Specialty';
        $doctorsBySpecialty[$specialtyName] = ($doctorsBySpecialty[$specialtyName] ?? 0) + 1;
    }
}

// Process appointments
if (!empty($appointmentsRef)) {
    foreach ($appointmentsRef as $appointment) {
        if (isset($appointment['scheduledate'])) {
            $scheduledDate = $appointment['scheduledate'];
            if (array_key_exists($scheduledDate, $next7Days)) {
                $next7Days[$scheduledDate]++;
            }
        }
    }
}

// Convert processed data to JSON for JavaScript
$patientsByCityJson = json_encode($patientsByCity);
$secretariesBySpecialtyJson = json_encode($secretariesBySpecialty);
$doctorsBySpecialtyJson = json_encode($doctorsBySpecialty);
$appointmentsDataJson = json_encode($next7Days);



// Fetch counts from Firebase
try {
    // Count Doctors
    $doctorsRef = $database->getReference('doctor');
    $doctorsData = $doctorsRef->getValue();
    $doctorsCount = $doctorsData ? count($doctorsData) : 0;

    // Count Nurses
    $nursesRef = $database->getReference('admin');
    $nursesData = $nursesRef->getValue();
    $nursesCount = $nursesData ? count($nursesData) : 0;

    // Count Patients
    $patientsRef = $database->getReference('patients');
    $patientsData = $patientsRef->getValue();
    $patientsCount = $patientsData ? count($patientsData) : 0;

    // Count Pharmacists
    $pharmacistsRef = $database->getReference('pharmacists');
    $pharmacistsData = $pharmacistsRef->getValue();
    $pharmacistsCount = $pharmacistsData ? count($pharmacistsData) : 0;
} catch (Exception $e) {
    // Handle Firebase exceptions
    $doctorsCount = $nursesCount = $patientsCount = $pharmacistsCount = 0;
    error_log("Error fetching data from Firebase: " . $e->getMessage());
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
    <link rel="stylesheet" href="dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

    <title>IT</title>
    <style>
        body{ 
            background: #F5F5F5;}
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
    background-color: #32CD32;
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
        background:#32CD32;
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

    .menu.active + .dash-body {
        margin-left: 250px;
    }
}

.overview-container {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 15px;
    padding: 25px;
    margin: 50px auto;
    max-width: 100%;
    box-sizing: border-box;
}

.overview-box {
    background-color: #f8f9fa;
    padding: 15px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    text-align: center;
    border: 1px solid #e0e0e0;
}

.overview-box h3 {
    font-size: 20px;
    color: #333;
    margin: 10px 0;
}

.overview-box p {
    font-size: 16px;
    color: #555;
}

.overview-box i {
    font-size: 35px;
    color: #32CD32;
}

/* Header Styling */
.header {
    background-color:  #32CD32;
    color: white;
    padding: 15px; 
    border-radius: 5px; 
    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2); 
    margin-bottom: 20px; 
    text-align: center; 
}

/* Quick Links and Editable Notes styling */
.quick-links, .notes {
    background-color: #f2f2f2;
    padding: 10px;
    margin-top: 20px;
    border-radius: 8px;
    width: 100%; 
    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
}

.quick-links h3, .notes h3 {
    color: #e67e22;
    font-size: 18px;
    margin-bottom: 10px;
}
.notes {
    margin-right: 15px;
}

.link-btn {
    display: block;
    width: 100%;
    background-color: #3498db;
    color: #fff;
    padding: 8px;
    text-align: left;
    margin: 5px 0;
    text-decoration: none;
    border-radius: 5px;
}

.link-btn:hover {
    background-color: #2980b9;
}

.editable-notes {
    width: 100%;
    border: 1px solid #ccc;
    border-radius: 5px;
    padding: 8px;
    resize: none;
    height: 400px;
}
.dashboard-container {
    display: grid;
    grid-template-columns: repeat(6, 1fr); 
    gap: 20px; 
    box-sizing: border-box; 
}

.dashboard-card {
    background-color: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 30px;
    text-align: center;
    transition: transform 0.2s ease;
    cursor: pointer;
    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
}

.dashboard-card:hover {
    transform: scale(1.05);
}

.dashboard-icon {
    font-size:70px;
    margin-bottom: 10px;
    color: #32CD32;
}

.dashboard-card a {
    text-decoration: none;
    color: inherit;
}

.dashboard-label {
    font-size: 16px;
    font-weight: bold;
    color: #333;
}

/* Flex container for Quick Links and Editable Notes */
.sidebar-container {
    display: flex;
    justify-content: space-between; 
    margin-top: 20px;
}

.sidebar-container > div {
    margin-left: 20px;
    width: 48%; 
}


.header-date {
    font-size: 16px;
    font-weight: bold;
    color: #ffffff; 
    text-align: right;
    margin: 0 20px;
}
.dashboard-items {
display: flex;
align-items: center;
justify-content: space-between;
padding: 25px;
border: 1px solid #ccc;
border-radius: 5px;
background: white   ;
height: 150px;
}
.chart-card {
        background-color: #f8f9fa; /* Match the gray background */
        padding: 15px; /* Slightly increased padding */
        border-radius: 8px; /* Same rounded corners */
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); /* Subtle shadow */
        border: 1px solid #e0e0e0; /* Light gray border */
        text-align: center;
    }

    .chart-card h3 {
        font-size: 16px; /* Font size for titles */
        color: #333; /* Darker gray text for better readability */
        margin-bottom: 10px; /* Space between title and canvas */
    }

    .chart-card canvas {
        max-height: 300px; /* Limit the height of the charts */
        margin: 0 auto; /* Center the chart inside the card */
    }

    .dashboard-content {
        gap: 10px; /* Reduce space between charts */
    }
    .header {
        display: flex;
        justify-content: center;
        align-items: center;
        background-color: #fff; /* White background */
        padding: 10px 20px;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); /* Subtle shadow */
    }

    .header-container {
        display: flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        max-width: 1200px; /* Limit header width */
    }

    .back-button {
        background-color: #e6f9ee; /* Light green background */
        color: #007bff; /* Blue text */
        border: none;
        border-radius: 5px;
        padding: 8px 15px;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 5px;
        cursor: pointer;
    }

    .header-title {
        font-size: 18px;
        font-weight: bold;
        color: #000; /* Black text */
        margin: 0;
    }

    .header-search {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .header-search input {
        width: 200px;
        padding: 8px;
        border: 1px solid #ccc;
        border-radius: 5px;
        font-size: 14px;
    }

    .search-button {
        background-color: #32cd32; /* Green background */
        color: #fff; /* White text */
        border: none;
        padding: 8px 15px;
        border-radius: 5px;
        font-size: 14px;
        cursor: pointer;
    }

    .header-date {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        color: #000;
    }

    .header-date .date {
        font-weight: bold;
    }

    .header-date i {
        color: #007bff; /* Blue calendar icon */
    }
     /* Header Search Container */
     .header-search {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    /* Search Input Field */
    .search-input {
        width: 250px;
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 5px;
        font-size: 14px;
        outline: none;
        transition: border-color 0.3s;
    }

    .search-input:focus {
        border-color: #32CD32; /* Green border on focus */
    }

    /* Search Button */
    .search-button {
        background-color: #32CD32; /* Green background */
        color: #fff; /* White text */
        border: none;
        padding: 8px 15px;
        border-radius: 5px;
        font-size: 14px;
        cursor: pointer;
        transition: background-color 0.3s;
    }

    .search-button:hover {
        background-color: #28a745; /* Darker green on hover */
    }
    .header-container {
        margin-bottom: 20px; /* Adds space between the header and the next section */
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
    </style>
</head>

<body>
    <!-- Mobile Header -->
    <div class="mobile-header">IT</div>

    <!-- Hamburger Menu -->
    <div id="hamburger-menu">
        <div class="bar"></div>
        <div class="bar"></div>
        <div class="bar"></div>
    </div>

    <div class="container">
        <!-- Sidebar Menu -->
        <div class="menu">
            <table class="menu-container" border="0">
                <tr>
                    <td style="padding:10px" colspan="2">
                        <table border="0" class="profile-container">
                            <tr>
                                <td width="30%" style="padding-left:20px" >
                                <p class="profile-title"><?php echo substr($username,0,50) ?></p>
                                <p class="profile-subtitle"><?php echo substr($useremail,0,50)  ?></p>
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
                        <td class="menu-btn menu-active">
                            <a href="dashboard.php" class="non-style-link-menu non-style-link-menu-active">
                                <p class="menu-text">Dashboard</p>
                            </a>
                        </td>
                    </tr>
                    <tr class="menu-row">
                        <td class="menu-btn ">
                            <a href="logs.php" class="non-style-link-menu">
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
            <table border="0" width="100%" style=" border-spacing: 0;margin:0;padding:0;margin-top:25px; ">
                <tr >
                    <td>
                        <p style="font-size: 30px;padding-left: 12px; text-align: left;font-weight: 600;">Dashboard</p>
                                           
                    </td>

                    <td width="15%">
                        <p style="font-size: 14px;color: rgb(119, 119, 119);padding: 0;margin: 0;text-align: right;">
                            Today's Date
                        </p>
                        <p class="heading-sub12" style="padding: 0;margin: 0;">
                        <?php 

                            // Set timezone
                            date_default_timezone_set('Asia/Manila');

                            // Get today's date
                            $today = date('Y-m-d');
                            echo $today;
                            ?>

                        </p>
                    </td>
                    <td width="10%">
                        <button  class="btn-label"  style="display: flex;justify-content: center;align-items: center;"><img src="../img/calendar.svg" width="100%"></button>
                    </td>
                </tr>
            </table>
            
            <div class="overview-container">
    <div class="overview-box">
        <h3>Doctors</h3>
        <p><?php echo $doctorsCount; ?></p>
        <i class="fas fa-user-md"></i>
    </div>
    <div class="overview-box">
        <h3>Admin</h3>
        <p><?php echo $nursesCount; ?></p>
        <i class="fas fa-user-nurse"></i>
    </div>
    <div class="overview-box">
        <h3>Patients</h3>
        <p><?php echo $patientsCount; ?></p>
        <i class="fas fa-heartbeat"></i>
    </div>
</div>


<div class="dashboard-content" style="display: flex; flex-wrap: wrap; gap: 20px; justify-content: center;margin: 50px 25px 30px 25px; ">
    <div class="chart-card">
        <h3>Patients by City</h3>
        <canvas id="patientsChart"></canvas>
    </div>
    <div class="chart-card">
        <h3>Secretaries per Department</h3>
        <canvas id="secretariesChart"></canvas>
    </div>
    <div class="chart-card">
        <h3>Doctors per Department</h3>
        <canvas id="doctorsChart"></canvas>
    </div>
    
</div>

</div>
</div>
    </div>
         

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    // Get data from PHP
    const patientsByCity = <?php echo $patientsByCityJson; ?>;
    const secretariesBySpecialty = <?php echo $secretariesBySpecialtyJson; ?>;
    const doctorsBySpecialty = <?php echo $doctorsBySpecialtyJson; ?>;
    const appointmentsData = <?php echo $appointmentsDataJson; ?>; 

    function renderChart(chartId, label, data) {
    const ctx = document.getElementById(chartId).getContext('2d');
    const dataValues = Object.values(data);
    const maxValue = Math.max(...dataValues); // Get the highest value in the dataset
    const roundedMax = Math.ceil(maxValue / 5) * 10; // Round up to the nearest multiple of 10

    const colors = [
        'rgba(255, 99, 132)',  // Red
        'rgba(54, 162, 235)',  // Blue
        'rgba(255, 206, 86)',  // Yellow
        'rgba(75, 192, 192)',  // Teal
        'rgba(153, 102, 255)', // Purple
        'rgba(255, 159, 64)',  // Orange
        'rgba(0, 204, 0)'      // Green
    ];

    const borderColors = [
        'rgba(255, 99, 132)',  // Red
        'rgba(54, 162, 235)',  // Blue
        'rgba(255, 206, 86)',  // Yellow
        'rgba(75, 192, 192)',  // Teal
        'rgba(153, 102, 255)', // Purple
        'rgba(255, 159, 64 )',  // Orange
        'rgba(0, 204, 0 )'      // Green
    ];

    new Chart(ctx, {
        type: 'bar', // Bar chart type
        data: {
            labels: Object.keys(data), // Labels on the y-axis
            datasets: [{
                label: label,
                data: dataValues,
                backgroundColor: Object.keys(data).map((_, index) => colors[index % colors.length]),
                borderColor: Object.keys(data).map((_, index) => borderColors[index % borderColors.length]),
                borderWidth: 1
            }]
        },
        options: {
            indexAxis: 'y', // Make the bars horizontal
            responsive: true,
            maintainAspectRatio: false, // Ensures the chart adjusts to the container
            plugins: {
                legend: {
                    display: false // Hide legend for a cleaner look
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1,
                        max: roundedMax // Dynamically set the max value
                    }
                },
                y: {
                    ticks: {
                        font: {
                            size: 10 // Adjust font size for the y-axis labels
                        }
                    }
                }
            }
        }
    });
}


      // Render all charts
    renderChart('patientsChart', 'Patients by City', patientsByCity);
    renderChart('secretariesChart', 'Secretaries per Department', secretariesBySpecialty);
    renderChart('doctorsChart', 'Doctors by Specialty', doctorsBySpecialty);
    renderChart('appointmentsChart', 'Appointments for Next 7 Days', appointmentsData, false); // Vertical chart for appointments
    renderChart('ratingsChart', 'Satisfaction Ratings', ratingsData, false); // Vertical chart for ratings

    // Notes handling
    function loadNotes() {
        const notesTextarea = document.getElementById('notes');
        const savedNotes = localStorage.getItem('dashboardNotes');
        if (savedNotes) {
            notesTextarea.value = savedNotes;
        }
    }

    function saveNotes() {
        const notesTextarea = document.getElementById('notes');
        localStorage.setItem('dashboardNotes', notesTextarea.value);
    }

    // Initialize notes on page load
    window.onload = () => {
        loadNotes();

        // Attach event listener for saving notes
        const notesTextarea = document.getElementById('notes');
        if (notesTextarea) {
            notesTextarea.addEventListener('input', saveNotes);
        }
    };

    // Hamburger menu functionality
    const menuButton = document.getElementById('hamburger-menu');
    const menu = document.querySelector('.menu');
    const dashBody = document.querySelector('.dash-body');

    menuButton.addEventListener('click', () => {
        menu.classList.toggle('active');
        dashBody.classList.toggle('active');
        menuButton.classList.toggle('active');
    });
</script>

</body>
</html>
