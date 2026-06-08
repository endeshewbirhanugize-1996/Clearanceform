<?php
// Start session
session_start();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'edulearn_db');

// Create database connection
function getConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    return $conn;
}

// Initialize database tables if they don't exist
function initDatabase() {
    $conn = getConnection();
    
    // Check if tables exist
    $check = $conn->query("SHOW TABLES LIKE 'users'");
    if ($check->num_rows == 0) {
        // Create tables
        $sql = "
        CREATE TABLE users (
            id INT PRIMARY KEY AUTO_INCREMENT,
            first_name VARCHAR(50) NOT NULL,
            last_name VARCHAR(50) NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            dob DATE NOT NULL,
            country VARCHAR(50) NOT NULL,
            profile_picture VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            status ENUM('active', 'inactive', 'suspended') DEFAULT 'active'
        );
        
        CREATE TABLE courses (
            id INT PRIMARY KEY AUTO_INCREMENT,
            title VARCHAR(200) NOT NULL,
            description TEXT,
            category VARCHAR(50),
            instructor_name VARCHAR(100),
            duration_hours INT,
            lessons_count INT,
            difficulty ENUM('beginner', 'intermediate', 'advanced') DEFAULT 'beginner',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        );
        
        CREATE TABLE user_courses (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT,
            course_id INT,
            enrollment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            progress_percentage DECIMAL(5,2) DEFAULT 0.00,
            status ENUM('enrolled', 'completed', 'in_progress') DEFAULT 'enrolled',
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
        );
        
        CREATE TABLE user_progress (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT,
            course_id INT,
            assignments_completed INT DEFAULT 0,
            assignments_total INT DEFAULT 0,
            study_hours DECIMAL(5,2) DEFAULT 0.00,
            last_accessed TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
        );
        
        CREATE TABLE certificates (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT,
            course_id INT,
            certificate_code VARCHAR(50) UNIQUE,
            issue_date DATE,
            expiry_date DATE NULL,
            file_path VARCHAR(255),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
        );
        ";
        
        if ($conn->multi_query($sql)) {
            // Insert sample courses
            $conn->next_result();
            $sampleCourses = "
            INSERT INTO courses (title, description, category, instructor_name, duration_hours, lessons_count, difficulty) VALUES
            ('Web Development Fundamentals', 'Learn HTML, CSS, and JavaScript to build modern, responsive websites.', 'Computer Science', 'Sarah Johnson', 8, 12, 'beginner'),
            ('Statistics & Probability', 'Master statistical concepts and probability theory with real-world applications.', 'Mathematics', 'Dr. Michael Chen', 10, 16, 'intermediate'),
            ('Spanish for Beginners', 'Learn basic Spanish vocabulary, grammar, and conversational skills.', 'Languages', 'Maria Rodriguez', 15, 20, 'beginner'),
            ('Introduction to Physics', 'Explore the fundamental principles of mechanics, energy, and motion.', 'Science', 'Prof. James Wilson', 12, 14, 'intermediate'),
            ('Digital Art & Design', 'Learn digital illustration and graphic design using modern tools.', 'Arts', 'Lisa Anderson', 18, 18, 'beginner'),
            ('Entrepreneurship 101', 'Learn how to start and grow a successful business from scratch.', 'Business', 'David Lee', 10, 10, 'intermediate');
            ";
            $conn->query($sampleCourses);
            
            // Insert demo user (password: demo123)
            $demoPassword = password_hash('demo123', PASSWORD_DEFAULT);
            $demoUser = "INSERT INTO users (first_name, last_name, email, password, dob, country) VALUES
            ('John', 'Student', 'student@edulearn.com', '$demoPassword', '2000-01-15', 'US')";
            $conn->query($demoUser);
        }
    }
    $conn->close();
}

// Call database initialization
initDatabase();

// Helper functions
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

function getUserByEmail($email) {
    $conn = getConnection();
    $email = sanitizeInput($email);
    
    $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        return $result->fetch_assoc();
    }
    
    $conn->close();
    return null;
}

function loginUser($email, $password) {
    $user = getUserByEmail($email);
    
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
        $_SESSION['user_first_name'] = $user['first_name'];
        return true;
    }
    
    return false;
}

function registerUser($userData) {
    $conn = getConnection();
    
    // Check if email already exists
    $existingUser = getUserByEmail($userData['email']);
    if ($existingUser) {
        $conn->close();
        return false;
    }
    
    $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, password, dob, country) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssss", 
        $userData['first_name'],
        $userData['last_name'],
        $userData['email'],
        $userData['password'],
        $userData['dob'],
        $userData['country']
    );
    
    if ($stmt->execute()) {
        $userId = $conn->insert_id;
        
        // Auto-login after registration
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_email'] = $userData['email'];
        $_SESSION['user_name'] = $userData['first_name'] . ' ' . $userData['last_name'];
        $_SESSION['user_first_name'] = $userData['first_name'];
        
        $conn->close();
        return $userId;
    }
    
    $conn->close();
    return false;
}

function getDashboardData($userId) {
    $conn = getConnection();
    $data = [];
    
    // Get user info
    $stmt = $conn->prepare("SELECT first_name, last_name, email, dob, country FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['user'] = $result->fetch_assoc();
    
    // Get enrolled courses count
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM user_courses WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['courses_enrolled'] = $result->fetch_assoc()['count'] ?? 0;
    
    // Get assignments completed
    $stmt = $conn->prepare("SELECT SUM(assignments_completed) as total FROM user_progress WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['assignments_completed'] = $result->fetch_assoc()['total'] ?? 24;
    
    // Get study hours
    $stmt = $conn->prepare("SELECT SUM(study_hours) as total FROM user_progress WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['study_hours'] = $result->fetch_assoc()['total'] ?? 156;
    
    // Get certificates count
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM certificates WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['certificates'] = $result->fetch_assoc()['count'] ?? 5;
    
    // Get enrolled courses
    $stmt = $conn->prepare("
        SELECT c.*, uc.progress_percentage, uc.status 
        FROM courses c 
        LEFT JOIN user_courses uc ON c.id = uc.course_id AND uc.user_id = ?
        WHERE uc.user_id = ? OR ? = 0
        LIMIT 6
    ");
    $userHasCourses = $data['courses_enrolled'] > 0 ? $userId : 0;
    $stmt->bind_param("iii", $userId, $userHasCourses, $userHasCourses);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['enrolled_courses'] = $result->fetch_all(MYSQLI_ASSOC);
    
    // Get recommended courses (not enrolled)
    $stmt = $conn->prepare("
        SELECT * FROM courses 
        WHERE id NOT IN (
            SELECT course_id FROM user_courses WHERE user_id = ?
        ) 
        LIMIT 3
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['recommended_courses'] = $result->fetch_all(MYSQLI_ASSOC);
    
    $conn->close();
    return $data;
}

function getAllCourses() {
    $conn = getConnection();
    $result = $conn->query("SELECT * FROM courses");
    $courses = $result->fetch_all(MYSQLI_ASSOC);
    $conn->close();
    return $courses;
}

function enrollCourse($userId, $courseId) {
    $conn = getConnection();
    
    // Check if already enrolled
    $stmt = $conn->prepare("SELECT id FROM user_courses WHERE user_id = ? AND course_id = ?");
    $stmt->bind_param("ii", $userId, $courseId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $conn->close();
        return false;
    }
    
    // Enroll user in course
    $stmt = $conn->prepare("INSERT INTO user_courses (user_id, course_id) VALUES (?, ?)");
    $stmt->bind_param("ii", $userId, $courseId);
    $success = $stmt->execute();
    
    $conn->close();
    return $success;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if ($action === 'login') {
            $email = sanitizeInput($_POST['email']);
            $password = $_POST['password'];
            
            if (loginUser($email, $password)) {
                echo json_encode(['success' => true, 'message' => 'Login successful']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid email or password']);
            }
            exit;
        }
        
        if ($action === 'register') {
            // Validate age
            $dob = new DateTime($_POST['dob']);
            $today = new DateTime();
            $age = $today->diff($dob)->y;
            
            if ($age < 13) {
                echo json_encode(['success' => false, 'message' => 'You must be at least 13 years old']);
                exit;
            }
            
            $userData = [
                'first_name' => sanitizeInput($_POST['firstName']),
                'last_name' => sanitizeInput($_POST['lastName']),
                'email' => sanitizeInput($_POST['email']),
                'password' => password_hash($_POST['password'], PASSWORD_DEFAULT),
                'dob' => $_POST['dob'],
                'country' => sanitizeInput($_POST['country'])
            ];
            
            if (registerUser($userData)) {
                echo json_encode(['success' => true, 'message' => 'Registration successful']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Email already registered']);
            }
            exit;
        }
        
        if ($action === 'enroll') {
            if (!isset($_SESSION['user_id'])) {
                echo json_encode(['success' => false, 'message' => 'Not logged in']);
                exit;
            }
            
            $userId = $_SESSION['user_id'];
            $courseId = (int)$_POST['courseId'];
            
            if (enrollCourse($userId, $courseId)) {
                echo json_encode(['success' => true, 'message' => 'Successfully enrolled in course']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Already enrolled in this course']);
            }
            exit;
        }
        
        if ($action === 'logout') {
            session_destroy();
            echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
            exit;
        }
    }
}

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']);
$currentUser = null;
$dashboardData = null;

if ($isLoggedIn) {
    $currentUser = [
        'id' => $_SESSION['user_id'],
        'email' => $_SESSION['user_email'],
        'name' => $_SESSION['user_name'],
        'first_name' => $_SESSION['user_first_name']
    ];
    $dashboardData = getDashboardData($_SESSION['user_id']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduLearn - Student Online Learning Platform</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        :root {
            --primary-color: #4361ee;
            --secondary-color: #3a0ca3;
            --accent-color: #4cc9f0;
            --light-color: #f8f9fa;
            --dark-color: #212529;
            --success-color: #4ade80;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --gray-color: #6c757d;
            --shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            --border-radius: 10px;
        }

        body {
            background-color: #f5f7fb;
            color: var(--dark-color);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Auth Pages Common Styles */
        .auth-container {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            padding: 20px;
        }

        .auth-box {
            background-color: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            width: 100%;
            max-width: 450px;
            padding: 40px;
            text-align: center;
        }

        .auth-logo {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 20px;
        }

        .auth-logo i {
            color: var(--secondary-color);
        }

        .auth-title {
            font-size: 1.8rem;
            margin-bottom: 10px;
            color: var(--dark-color);
        }

        .auth-subtitle {
            color: var(--gray-color);
            margin-bottom: 30px;
        }

        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark-color);
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 6px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            outline: none;
        }

        .form-control.error {
            border-color: var(--danger-color);
        }

        .form-control.success {
            border-color: var(--success-color);
        }

        .error-message {
            color: var(--danger-color);
            font-size: 0.85rem;
            margin-top: 5px;
            display: none;
        }

        .form-row {
            display: flex;
            gap: 15px;
        }

        .form-row .form-group {
            flex: 1;
        }

        .auth-btn {
            width: 100%;
            padding: 14px;
            background-color: var(--primary-color);
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s ease;
            margin-top: 10px;
        }

        .auth-btn:hover {
            background-color: var(--secondary-color);
        }

        .auth-btn:disabled {
            background-color: var(--gray-color);
            cursor: not-allowed;
        }

        .auth-options {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
            font-size: 0.9rem;
        }

        .remember-me {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .forgot-password {
            color: var(--primary-color);
            text-decoration: none;
        }

        .forgot-password:hover {
            text-decoration: underline;
        }

        .auth-switch {
            margin-top: 25px;
            color: var(--gray-color);
        }

        .auth-switch a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
            cursor: pointer;
        }

        .auth-switch a:hover {
            text-decoration: underline;
        }

        .demo-credentials {
            margin-top: 25px;
            padding: 15px;
            background-color: rgba(67, 97, 238, 0.1);
            border-radius: 6px;
            text-align: left;
        }

        .demo-credentials h4 {
            margin-bottom: 10px;
            color: var(--secondary-color);
        }

        .progress-steps {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
            position: relative;
        }

        .progress-steps:before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 2px;
            background-color: #e9ecef;
            transform: translateY(-50%);
            z-index: 1;
        }

        .step {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            align-items: center;
            flex: 1;
        }

        .step-circle {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: white;
            border: 2px solid #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            color: var(--gray-color);
            margin-bottom: 8px;
        }

        .step.active .step-circle {
            background-color: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
        }

        .step.completed .step-circle {
            background-color: var(--success-color);
            color: white;
            border-color: var(--success-color);
        }

        .step-label {
            font-size: 0.85rem;
            color: var(--gray-color);
        }

        .step.active .step-label {
            color: var(--primary-color);
            font-weight: 600;
        }

        .auth-step {
            display: none;
        }

        .auth-step.active {
            display: block;
        }

        .password-strength {
            margin-top: 10px;
        }

        .strength-bar {
            height: 5px;
            background-color: #e9ecef;
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 5px;
        }

        .strength-fill {
            height: 100%;
            width: 0%;
            border-radius: 3px;
            transition: width 0.3s ease, background-color 0.3s ease;
        }

        .strength-text {
            font-size: 0.85rem;
            color: var(--gray-color);
        }

        .terms-check {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 20px;
        }

        .terms-check input {
            margin-top: 4px;
        }

        .terms-check label {
            font-size: 0.9rem;
        }

        .terms-check a {
            color: var(--primary-color);
            text-decoration: none;
        }

        /* Header Styles */
        header {
            background-color: white;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary-color);
            text-decoration: none;
        }

        .logo i {
            color: var(--secondary-color);
        }

        .user-menu {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
        }

        .logout-btn {
            padding: 8px 16px;
            background-color: transparent;
            color: var(--danger-color);
            border: 2px solid var(--danger-color);
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .logout-btn:hover {
            background-color: var(--danger-color);
            color: white;
        }

        /* Main Layout */
        .main-layout {
            display: flex;
            margin-top: 30px;
            gap: 30px;
            flex: 1;
        }

        /* Sidebar Navigation */
        .sidebar {
            flex: 0 0 250px;
            background-color: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 25px 20px;
            height: fit-content;
            position: sticky;
            top: 90px;
        }

        .nav-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--secondary-color);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-menu {
            list-style: none;
            margin-bottom: 30px;
        }

        .nav-item {
            margin-bottom: 8px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 15px;
            border-radius: 8px;
            color: var(--dark-color);
            text-decoration: none;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .nav-link:hover, .nav-link.active {
            background-color: rgba(67, 97, 238, 0.1);
            color: var(--primary-color);
        }

        .nav-link i {
            width: 20px;
            text-align: center;
        }

        .progress-section {
            margin-top: 30px;
        }

        .progress-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
        }

        .progress-bar {
            height: 8px;
            background-color: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
            margin-bottom: 10px;
        }

        .progress-fill {
            height: 100%;
            background-color: var(--success-color);
            border-radius: 4px;
            width: 65%;
        }

        /* Main Content */
        .main-content {
            flex: 1;
        }

        .welcome-section {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            border-radius: var(--border-radius);
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: var(--shadow);
        }

        .welcome-section h1 {
            font-size: 2.2rem;
            margin-bottom: 10px;
        }

        .welcome-section p {
            opacity: 0.9;
            max-width: 600px;
        }

        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .card {
            background-color: white;
            border-radius: var(--border-radius);
            padding: 25px;
            box-shadow: var(--shadow);
            transition: transform 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }

        .card-icon.blue {
            background-color: var(--primary-color);
        }

        .card-icon.green {
            background-color: var(--success-color);
        }

        .card-icon.orange {
            background-color: var(--warning-color);
        }

        .card-icon.purple {
            background-color: var(--secondary-color);
        }

        .card-title {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .card-value {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .card-subtext {
            color: var(--gray-color);
            font-size: 0.9rem;
        }

        .courses-section {
            margin-bottom: 40px;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark-color);
        }

        .btn {
            padding: 10px 20px;
            border-radius: 6px;
            border: none;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-primary {
            background-color: var(--primary-color);
            color: white;
        }

        .btn-primary:hover {
            background-color: var(--secondary-color);
        }

        .btn-outline {
            background-color: transparent;
            color: var(--primary-color);
            border: 2px solid var(--primary-color);
        }

        .btn-outline:hover {
            background-color: rgba(67, 97, 238, 0.1);
        }

        .btn-small {
            padding: 8px 16px;
            font-size: 0.9rem;
        }

        .course-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 25px;
        }

        .course-card {
            background-color: white;
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: transform 0.3s ease;
        }

        .course-card:hover {
            transform: translateY(-5px);
        }

        .course-image {
            height: 160px;
            background-color: var(--accent-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
        }

        .course-content {
            padding: 20px;
        }

        .course-category {
            display: inline-block;
            background-color: rgba(67, 97, 238, 0.1);
            color: var(--primary-color);
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .course-title {
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .course-description {
            color: var(--gray-color);
            margin-bottom: 20px;
            font-size: 0.95rem;
        }

        .course-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 15px;
            border-top: 1px solid #e9ecef;
        }

        .course-stats {
            display: flex;
            gap: 15px;
        }

        .course-stat {
            display: flex;
            align-items: center;
            gap: 5px;
            color: var(--gray-color);
            font-size: 0.9rem;
        }

        /* Footer */
        footer {
            background-color: white;
            padding: 40px 0 20px;
            margin-top: 60px;
            box-shadow: 0 -4px 12px rgba(0, 0, 0, 0.05);
        }

        .footer-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 40px;
            margin-bottom: 30px;
        }

        .footer-column h3 {
            font-size: 1.2rem;
            margin-bottom: 20px;
            color: var(--secondary-color);
        }

        .footer-links {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 10px;
        }

        .footer-links a {
            color: var(--gray-color);
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .footer-links a:hover {
            color: var(--primary-color);
        }

        .copyright {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid #e9ecef;
            color: var(--gray-color);
            font-size: 0.9rem;
        }

        /* Hidden class for toggling visibility */
        .hidden {
            display: none !important;
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .main-layout {
                flex-direction: column;
            }

            .sidebar {
                position: static;
                width: 100%;
            }

            .dashboard-cards {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .dashboard-cards, .course-cards {
                grid-template-columns: 1fr;
            }

            .header-content {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }

            .welcome-section h1 {
                font-size: 1.8rem;
            }
            
            .auth-box {
                padding: 30px 20px;
            }
            
            .form-row {
                flex-direction: column;
                gap: 0;
            }
        }
    </style>
</head>
<body>
    <?php if (!$isLoggedIn): ?>
    <!-- Authentication Pages (shown when not logged in) -->
    
    <!-- Login Page -->
    <div id="loginPage" class="auth-container">
        <div class="auth-box">
            <div class="auth-logo">
                <i class="fas fa-graduation-cap"></i>
                <span>EduLearn</span>
            </div>
            <h2 class="auth-title">Welcome Back</h2>
            <p class="auth-subtitle">Sign in to continue to your learning dashboard</p>
            
            <form id="loginForm">
                <div class="form-group">
                    <label for="loginEmail">Email Address</label>
                    <input type="email" id="loginEmail" class="form-control" placeholder="Enter your email" value="student@edulearn.com" required>
                    <div class="error-message" id="loginEmailError">Please enter a valid email address</div>
                </div>
                
                <div class="form-group">
                    <label for="loginPassword">Password</label>
                    <input type="password" id="loginPassword" class="form-control" placeholder="Enter your password" value="demo123" required>
                    <div class="error-message" id="loginPasswordError">Password must be at least 6 characters</div>
                </div>
                
                <div class="auth-options">
                    <div class="remember-me">
                        <input type="checkbox" id="remember">
                        <label for="remember">Remember me</label>
                    </div>
                    <a href="#" id="forgotPassword" class="forgot-password">Forgot password?</a>
                </div>
                
                <button type="submit" class="auth-btn" id="loginBtn">Sign In</button>
                
                <div class="auth-switch">
                    Don't have an account? <a id="goToRegister">Sign up here</a>
                </div>
                
                <div class="demo-credentials">
                    <h4>Demo Credentials:</h4>
                    <p><strong>Email:</strong> student@edulearn.com</p>
                    <p><strong>Password:</strong> demo123</p>
                    <p><em>Or create a new account</em></p>
                </div>
            </form>
        </div>
    </div>

    <!-- Registration Page -->
    <div id="registerPage" class="auth-container hidden">
        <div class="auth-box">
            <div class="auth-logo">
                <i class="fas fa-graduation-cap"></i>
                <span>EduLearn</span>
            </div>
            <h2 class="auth-title">Create Account</h2>
            <p class="auth-subtitle">Join thousands of students learning online</p>
            
            <!-- Registration Steps Progress -->
            <div class="progress-steps">
                <div class="step active" id="step1">
                    <div class="step-circle">1</div>
                    <div class="step-label">Personal</div>
                </div>
                <div class="step" id="step2">
                    <div class="step-circle">2</div>
                    <div class="step-label">Account</div>
                </div>
                <div class="step" id="step3">
                    <div class="step-circle">3</div>
                    <div class="step-label">Confirm</div>
                </div>
            </div>
            
            <!-- Registration Form -->
            <form id="registerForm">
                <!-- Step 1: Personal Information -->
                <div class="auth-step active" id="registerStep1">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="firstName">First Name</label>
                            <input type="text" id="firstName" class="form-control" placeholder="Enter first name" required>
                            <div class="error-message" id="firstNameError">First name is required</div>
                        </div>
                        <div class="form-group">
                            <label for="lastName">Last Name</label>
                            <input type="text" id="lastName" class="form-control" placeholder="Enter last name" required>
                            <div class="error-message" id="lastNameError">Last name is required</div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="dob">Date of Birth</label>
                        <input type="date" id="dob" class="form-control" required>
                        <div class="error-message" id="dobError">You must be at least 13 years old</div>
                    </div>
                    
                    <div class="form-group">
                        <label for="country">Country</label>
                        <select id="country" class="form-control" required>
                            <option value="">Select Country</option>
                            <option value="US">United States</option>
                            <option value="UK">United Kingdom</option>
                            <option value="CA">Canada</option>
                            <option value="AU">Australia</option>
                            <option value="IN">India</option>
                            <option value="DE">Germany</option>
                            <option value="FR">France</option>
                            <option value="JP">Japan</option>
                            <option value="BR">Brazil</option>
                            <option value="NG">Nigeria</option>
                            <option value="ZA">South Africa</option>
                        </select>
                        <div class="error-message" id="countryError">Please select your country</div>
                    </div>
                    
                    <button type="button" class="auth-btn" id="nextStep1">Next</button>
                    
                    <div class="auth-switch">
                        Already have an account? <a id="goToLoginFromStep1">Sign in here</a>
                    </div>
                </div>
                
                <!-- Step 2: Account Information -->
                <div class="auth-step" id="registerStep2">
                    <div class="form-group">
                        <label for="registerEmail">Email Address</label>
                        <input type="email" id="registerEmail" class="form-control" placeholder="Enter your email" required>
                        <div class="error-message" id="registerEmailError">Please enter a valid email address</div>
                    </div>
                    
                    <div class="form-group">
                        <label for="registerPassword">Password</label>
                        <input type="password" id="registerPassword" class="form-control" placeholder="Create a password" required>
                        <div class="error-message" id="registerPasswordError">Password must be at least 8 characters with letters and numbers</div>
                        
                        <div class="password-strength">
                            <div class="strength-bar">
                                <div class="strength-fill" id="passwordStrengthBar"></div>
                            </div>
                            <div class="strength-text" id="passwordStrengthText">Password strength: None</div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirmPassword">Confirm Password</label>
                        <input type="password" id="confirmPassword" class="form-control" placeholder="Confirm your password" required>
                        <div class="error-message" id="confirmPasswordError">Passwords do not match</div>
                    </div>
                    
                    <div class="form-row">
                        <button type="button" class="btn btn-outline" id="prevStep2" style="flex: 1;">Back</button>
                        <button type="button" class="auth-btn" id="nextStep2" style="flex: 1;">Next</button>
                    </div>
                </div>
                
                <!-- Step 3: Confirmation -->
                <div class="auth-step" id="registerStep3">
                    <div class="form-group">
                        <h3 style="margin-bottom: 15px; color: var(--secondary-color);">Review Your Information</h3>
                        <div style="background-color: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px;">
                            <p><strong>Name:</strong> <span id="reviewName">-</span></p>
                            <p><strong>Date of Birth:</strong> <span id="reviewDOB">-</span></p>
                            <p><strong>Country:</strong> <span id="reviewCountry">-</span></p>
                            <p><strong>Email:</strong> <span id="reviewEmail">-</span></p>
                        </div>
                    </div>
                    
                    <div class="terms-check">
                        <input type="checkbox" id="terms" required>
                        <label for="terms">
                            I agree to the <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a>. I confirm that I am at least 13 years old.
                        </label>
                    </div>
                    <div class="error-message" id="termsError">You must agree to the terms and conditions</div>
                    
                    <div class="form-row">
                        <button type="button" class="btn btn-outline" id="prevStep3" style="flex: 1;">Back</button>
                        <button type="submit" class="auth-btn" id="registerBtn" style="flex: 1;">Create Account</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Forgot Password Page -->
    <div id="forgotPasswordPage" class="auth-container hidden">
        <div class="auth-box">
            <div class="auth-logo">
                <i class="fas fa-graduation-cap"></i>
                <span>EduLearn</span>
            </div>
            <h2 class="auth-title">Reset Password</h2>
            <p class="auth-subtitle">Enter your email to receive a password reset link</p>
            
            <form id="forgotPasswordForm">
                <div class="form-group">
                    <label for="forgotEmail">Email Address</label>
                    <input type="email" id="forgotEmail" class="form-control" placeholder="Enter your email" required>
                    <div class="error-message" id="forgotEmailError">Please enter a valid email address</div>
                </div>
                
                <button type="submit" class="auth-btn" id="resetPasswordBtn">Send Reset Link</button>
                
                <div class="auth-switch">
                    Remember your password? <a id="goToLoginFromForgot">Sign in here</a>
                </div>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- Main Application (shown when logged in) -->
    
    <!-- Header -->
    <header>
        <div class="container">
            <div class="header-content">
                <a href="#" class="logo">
                    <i class="fas fa-graduation-cap"></i>
                    <span>EduLearn</span>
                </a>
                <div class="user-menu">
                    <div class="user-profile">
                        <div class="user-avatar" id="userAvatar">
                            <?php 
                            $initials = '';
                            if ($dashboardData && isset($dashboardData['user'])) {
                                $initials = strtoupper(
                                    substr($dashboardData['user']['first_name'], 0, 1) . 
                                    substr($dashboardData['user']['last_name'], 0, 1)
                                );
                            }
                            echo $initials;
                            ?>
                        </div>
                        <div class="user-info">
                            <div class="user-name" id="userName">
                                <?php echo htmlspecialchars($currentUser['name'] ?? 'User'); ?>
                            </div>
                            <div class="user-role">Student</div>
                        </div>
                    </div>
                    <button id="logoutBtn" class="logout-btn">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </button>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="container">
        <div class="main-layout">
            <!-- Sidebar Navigation -->
            <nav class="sidebar">
                <div class="nav-title">
                    <i class="fas fa-bars"></i>
                    <span>Navigation</span>
                </div>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="#" class="nav-link active active-button">
                            <i class="fas fa-home"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="#" class="nav-link active-button">
                            <i class="fas fa-book-open"></i>
                            <span>My Courses</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="#" class="nav-link active-button">
                            <i class="fas fa-tasks"></i>
                            <span>Assignments</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="#" class="nav-link active-button">
                            <i class="fas fa-chart-line"></i>
                            <span>Grades</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="#" class="nav-link active-button">
                            <i class="fas fa-comments"></i>
                            <span>Discussions</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="#" class="nav-link active-button">
                            <i class="fas fa-calendar-alt"></i>
                            <span>Calendar</span>
                        </a>
                    </li>
                </ul>

                <div class="progress-section">
                    <div class="progress-title">
                        <span>Learning Progress</span>
                        <span>65%</span>
                    </div>
                    <div class="progress-bar">
                        <div class="progress-fill"></div>
                    </div>
                    <p>Complete 8 of 12 courses</p>
                </div>

                <div class="quick-links">
                    <div class="nav-title">
                        <i class="fas fa-link"></i>
                        <span>Quick Links</span>
                    </div>
                    <ul class="nav-menu">
                        <li class="nav-item">
                            <a href="#" class="nav-link active-button">
                                <i class="fas fa-file-alt"></i>
                                <span>Study Resources</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link active-button">
                                <i class="fas fa-user-friends"></i>
                                <span>Find a Tutor</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link active-button">
                                <i class="fas fa-book"></i>
                                <span>Digital Library</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link active-button">
                                <i class="fas fa-question-circle"></i>
                                <span>Help Center</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Main Content Area -->
            <main class="main-content">
                <section class="welcome-section">
                    <h1>Welcome back, <span id="welcomeUserName"><?php echo htmlspecialchars($currentUser['first_name'] ?? 'User'); ?></span>!</h1>
                    <p>Continue your learning journey with EduLearn's interactive courses.</p>
                    <button class="btn btn-primary active-button" style="margin-top: 20px;" onclick="loadDashboardData()">
                        <i class="fas fa-sync-alt"></i> Refresh Dashboard
                    </button>
                </section>

                <div class="dashboard-cards">
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon blue">
                                <i class="fas fa-book"></i>
                            </div>
                            <span class="card-subtext">Active</span>
                        </div>
                        <div class="card-title">Enrolled Courses</div>
                        <div class="card-value" id="coursesEnrolled">
                            <?php echo $dashboardData['courses_enrolled'] ?? 0; ?>
                        </div>
                        <button class="btn btn-outline btn-small active-button" style="margin-top: 15px;">View All</button>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon green">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <span class="card-subtext">Completed</span>
                        </div>
                        <div class="card-title">Assignments Done</div>
                        <div class="card-value" id="assignmentsCompleted">
                            <?php echo $dashboardData['assignments_completed'] ?? 0; ?>
                        </div>
                        <button class="btn btn-outline btn-small active-button" style="margin-top: 15px;">View All</button>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon orange">
                                <i class="fas fa-clock"></i>
                            </div>
                            <span class="card-subtext">Pending</span>
                        </div>
                        <div class="card-title">Hours Studied</div>
                        <div class="card-value" id="studyHours">
                            <?php echo $dashboardData['study_hours'] ?? 0; ?>
                        </div>
                        <button class="btn btn-outline btn-small active-button" style="margin-top: 15px;">See Analytics</button>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon purple">
                                <i class="fas fa-trophy"></i>
                            </div>
                            <span class="card-subtext">Achieved</span>
                        </div>
                        <div class="card-title">Certificates</div>
                        <div class="card-value" id="certificates">
                            <?php echo $dashboardData['certificates'] ?? 0; ?>
                        </div>
                        <button class="btn btn-outline btn-small active-button" style="margin-top: 15px;">View All</button>
                    </div>
                </div>

                <section class="courses-section">
                    <div class="section-header">
                        <h2 class="section-title">My Courses</h2>
                        <button class="btn btn-outline active-button">View All Courses</button>
                    </div>

                    <div id="enrolledCourses" class="course-cards">
                        <?php if (isset($dashboardData['enrolled_courses']) && !empty($dashboardData['enrolled_courses'])): ?>
                            <?php foreach ($dashboardData['enrolled_courses'] as $course): ?>
                                <div class="course-card">
                                    <div class="course-image" style="background-color: #<?php echo substr(md5($course['id']), 0, 6); ?>">
                                        <i class="fas fa-<?php echo getCourseIcon($course['category']); ?>"></i>
                                    </div>
                                    <div class="course-content">
                                        <span class="course-category"><?php echo htmlspecialchars($course['category']); ?></span>
                                        <h3 class="course-title"><?php echo htmlspecialchars($course['title']); ?></h3>
                                        <p class="course-description"><?php echo htmlspecialchars($course['description']); ?></p>
                                        <?php if (isset($course['progress_percentage'])): ?>
                                        <div style="margin: 10px 0;">
                                            <div class="progress-bar">
                                                <div class="progress-fill" style="width: <?php echo $course['progress_percentage']; ?>%"></div>
                                            </div>
                                            <small>Progress: <?php echo $course['progress_percentage']; ?>%</small>
                                        </div>
                                        <?php endif; ?>
                                        <div class="course-footer">
                                            <div class="course-stats">
                                                <div class="course-stat">
                                                    <i class="fas fa-play-circle"></i>
                                                    <span><?php echo $course['lessons_count']; ?> Lessons</span>
                                                </div>
                                                <div class="course-stat">
                                                    <i class="fas fa-clock"></i>
                                                    <span><?php echo $course['duration_hours']; ?> Hours</span>
                                                </div>
                                            </div>
                                            <button onclick="continueCourse(<?php echo $course['id']; ?>)" class="btn btn-primary btn-small active-button">
                                                Continue
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p>No courses enrolled yet. Browse recommended courses below!</p>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="courses-section">
                    <div class="section-header">
                        <h2 class="section-title">Recommended For You</h2>
                        <button class="btn btn-outline active-button">See More</button>
                    </div>

                    <div id="recommendedCourses" class="course-cards">
                        <?php if (isset($dashboardData['recommended_courses']) && !empty($dashboardData['recommended_courses'])): ?>
                            <?php foreach ($dashboardData['recommended_courses'] as $course): ?>
                                <div class="course-card">
                                    <div class="course-content">
                                        <span class="course-category"><?php echo htmlspecialchars($course['category']); ?></span>
                                        <h3 class="course-title"><?php echo htmlspecialchars($course['title']); ?></h3>
                                        <p class="course-description"><?php echo htmlspecialchars($course['description']); ?></p>
                                        <div class="course-footer">
                                            <div class="course-stats">
                                                <div class="course-stat">
                                                    <i class="fas fa-play-circle"></i>
                                                    <span><?php echo $course['lessons_count']; ?> Lessons</span>
                                                </div>
                                                <div class="course-stat">
                                                    <i class="fas fa-clock"></i>
                                                    <span><?php echo $course['duration_hours']; ?> Hours</span>
                                                </div>
                                                <div class="course-stat">
                                                    <i class="fas fa-user"></i>
                                                    <span><?php echo htmlspecialchars($course['instructor_name']); ?></span>
                                                </div>
                                            </div>
                                            <button onclick="enrollInCourse(<?php echo $course['id']; ?>)" class="btn btn-primary btn-small active-button">
                                                Enroll Now
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p>No recommended courses available at the moment.</p>
                        <?php endif; ?>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-column">
                    <h3>EduLearn</h3>
                    <p>An interactive online learning platform for students worldwide. Access courses, track progress, and achieve your learning goals.</p>
                    <div class="social-links" style="margin-top: 15px; display: flex; gap: 15px;">
                        <a href="#" class="active-button" style="color: var(--primary-color);"><i class="fab fa-facebook"></i></a>
                        <a href="#" class="active-button" style="color: var(--primary-color);"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="active-button" style="color: var(--primary-color);"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="active-button" style="color: var(--primary-color);"><i class="fab fa-linkedin"></i></a>
                    </div>
                </div>
                <div class="footer-column">
                    <h3>Quick Links</h3>
                    <ul class="footer-links">
                        <li><a href="#">Home</a></li>
                        <li><a href="#">All Courses</a></li>
                        <li><a href="#">Pricing</a></li>
                        <li><a href="#">Instructors</a></li>
                        <li><a href="#">Blog</a></li>
                    </ul>
                </div>
                <div class="footer-column">
                    <h3>Support</h3>
                    <ul class="footer-links">
                        <li><a href="#">Help Center</a></li>
                        <li><a href="#">FAQ</a></li>
                        <li><a href="#">Contact Us</a></li>
                        <li><a href="#">Privacy Policy</a></li>
                        <li><a href="#">Terms of Service</a></li>
                    </ul>
                </div>
                <div class="footer-column">
                    <h3>Contact Info</h3>
                    <ul class="footer-links">
                        <li><i class="fas fa-envelope"></i> support@edulearn.com</li>
                        <li><i class="fas fa-phone"></i> +1 (555) 123-4567</li>
                        <li><i class="fas fa-map-marker-alt"></i> 123 Education St, Learn City</li>
                    </ul>
                </div>
            </div>
            <div class="copyright">
                <p>© 2023 EduLearn. All rights reserved. Designed for interactive online learning.</p>
            </div>
        </div>
    </footer>
    <?php endif; ?>

    <script>
        // Helper function to get course icon
        function getCourseIcon(category) {
            const icons = {
                'Computer Science': 'code',
                'Mathematics': 'calculator',
                'Languages': 'language',
                'Science': 'flask',
                'Arts': 'palette',
                'Business': 'chart-line'
            };
            return icons[category] || 'book';
        }

        <?php if (!$isLoggedIn): ?>
        // Authentication JavaScript
        
        // Page elements
        const loginPage = document.getElementById('loginPage');
        const registerPage = document.getElementById('registerPage');
        const forgotPasswordPage = document.getElementById('forgotPasswordPage');
        
        // Navigation between auth pages
        document.getElementById('goToRegister')?.addEventListener('click', showRegister);
        document.getElementById('goToLoginFromStep1')?.addEventListener('click', showLogin);
        document.getElementById('goToLoginFromForgot')?.addEventListener('click', showLogin);
        document.getElementById('forgotPassword')?.addEventListener('click', showForgotPassword);
        
        // Login form submission
        document.getElementById('loginForm')?.addEventListener('submit', handleLogin);
        
        // Registration form navigation
        let currentStep = 1;
        document.getElementById('nextStep1')?.addEventListener('click', () => validateStep1());
        document.getElementById('prevStep2')?.addEventListener('click', () => goToStep(1));
        document.getElementById('nextStep2')?.addEventListener('click', () => validateStep2());
        document.getElementById('prevStep3')?.addEventListener('click', () => goToStep(2));
        document.getElementById('registerForm')?.addEventListener('submit', handleRegistration);
        
        // Forgot password form
        document.getElementById('forgotPasswordForm')?.addEventListener('submit', handleForgotPassword);
        
        // Password strength indicator
        document.getElementById('registerPassword')?.addEventListener('input', updatePasswordStrength);
        
        // Page display functions
        function showLogin() {
            loginPage.classList.remove('hidden');
            registerPage.classList.add('hidden');
            forgotPasswordPage.classList.add('hidden');
            resetLoginForm();
        }
        
        function showRegister() {
            loginPage.classList.add('hidden');
            registerPage.classList.remove('hidden');
            forgotPasswordPage.classList.add('hidden');
            resetRegistrationForm();
        }
        
        function showForgotPassword() {
            loginPage.classList.add('hidden');
            registerPage.classList.add('hidden');
            forgotPasswordPage.classList.remove('hidden');
            resetForgotPasswordForm();
        }
        
        // Form handling functions
        async function handleLogin(e) {
            e.preventDefault();
            
            const email = document.getElementById('loginEmail').value;
            const password = document.getElementById('loginPassword').value;
            
            // Validate inputs
            if (!validateEmail(email)) {
                showError('loginEmailError', 'Please enter a valid email address');
                return;
            }
            
            if (!validatePassword(password)) {
                showError('loginPasswordError', 'Password must be at least 6 characters');
                return;
            }
            
            // Show loading state
            const loginBtn = document.getElementById('loginBtn');
            loginBtn.disabled = true;
            loginBtn.textContent = 'Signing in...';
            
            try {
                const formData = new FormData();
                formData.append('action', 'login');
                formData.append('email', email);
                formData.append('password', password);
                
                const response = await fetch('', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showNotification(`Welcome back!`);
                    // Reload page to show dashboard
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    showError('loginPasswordError', result.message);
                    showNotification(result.message, 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showNotification('An error occurred. Please try again.', 'error');
            } finally {
                // Reset button state
                loginBtn.disabled = false;
                loginBtn.textContent = 'Sign In';
            }
        }
        
        async function handleRegistration(e) {
            e.preventDefault();
            
            // Validate terms agreement
            if (!document.getElementById('terms').checked) {
                showError('termsError', 'You must agree to the terms and conditions');
                return;
            }
            
            // Get form data
            const userData = {
                firstName: document.getElementById('firstName').value,
                lastName: document.getElementById('lastName').value,
                email: document.getElementById('registerEmail').value,
                password: document.getElementById('registerPassword').value,
                dob: document.getElementById('dob').value,
                country: document.getElementById('country').value
            };
            
            // Show loading state
            const registerBtn = document.getElementById('registerBtn');
            registerBtn.disabled = true;
            registerBtn.textContent = 'Creating Account...';
            
            try {
                const formData = new FormData();
                formData.append('action', 'register');
                formData.append('firstName', userData.firstName);
                formData.append('lastName', userData.lastName);
                formData.append('email', userData.email);
                formData.append('password', userData.password);
                formData.append('dob', userData.dob);
                formData.append('country', userData.country);
                
                const response = await fetch('', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showNotification(`Welcome to EduLearn!`);
                    // Reload page to show dashboard
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    showNotification(result.message, 'error');
                    // Go back to step 2 to fix email
                    goToStep(2);
                }
            } catch (error) {
                console.error('Error:', error);
                showNotification('An error occurred. Please try again.', 'error');
            } finally {
                // Reset button state
                registerBtn.disabled = false;
                registerBtn.textContent = 'Create Account';
            }
        }
        
        function handleForgotPassword(e) {
            e.preventDefault();
            
            const email = document.getElementById('forgotEmail').value;
            
            if (!validateEmail(email)) {
                showError('forgotEmailError', 'Please enter a valid email address');
                return;
            }
            
            // In a real app, you would send a password reset email here
            showNotification(`Password reset link sent to ${email}. Please check your email.`);
            showLogin();
        }
        
        // Registration step functions
        function validateStep1() {
            const firstName = document.getElementById('firstName').value;
            const lastName = document.getElementById('lastName').value;
            const dob = document.getElementById('dob').value;
            const country = document.getElementById('country').value;
            
            let isValid = true;
            
            // Validate first name
            if (!firstName.trim()) {
                showError('firstNameError', 'First name is required');
                isValid = false;
            } else {
                hideError('firstNameError');
            }
            
            // Validate last name
            if (!lastName.trim()) {
                showError('lastNameError', 'Last name is required');
                isValid = false;
            } else {
                hideError('lastNameError');
            }
            
            // Validate date of birth
            if (!dob) {
                showError('dobError', 'Date of birth is required');
                isValid = false;
            } else {
                const birthDate = new Date(dob);
                const today = new Date();
                const age = today.getFullYear() - birthDate.getFullYear();
                
                if (age < 13) {
                    showError('dobError', 'You must be at least 13 years old');
                    isValid = false;
                } else {
                    hideError('dobError');
                }
            }
            
            // Validate country
            if (!country) {
                showError('countryError', 'Please select your country');
                isValid = false;
            } else {
                hideError('countryError');
            }
            
            if (isValid) {
                goToStep(2);
            }
        }
        
        function validateStep2() {
            const email = document.getElementById('registerEmail').value;
            const password = document.getElementById('registerPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            
            let isValid = true;
            
            // Validate email
            if (!validateEmail(email)) {
                showError('registerEmailError', 'Please enter a valid email address');
                isValid = false;
            } else {
                hideError('registerEmailError');
            }
            
            // Validate password
            if (!validatePassword(password, true)) {
                showError('registerPasswordError', 'Password must be at least 8 characters with letters and numbers');
                isValid = false;
            } else {
                hideError('registerPasswordError');
            }
            
            // Validate password confirmation
            if (password !== confirmPassword) {
                showError('confirmPasswordError', 'Passwords do not match');
                isValid = false;
            } else {
                hideError('confirmPasswordError');
            }
            
            if (isValid) {
                updateReviewInformation();
                goToStep(3);
            }
        }
        
        function goToStep(stepNumber) {
            // Hide all steps
            document.querySelectorAll('.auth-step').forEach(step => {
                step.classList.remove('active');
            });
            
            // Show the target step
            document.getElementById(`registerStep${stepNumber}`).classList.add('active');
            
            // Update progress steps
            document.querySelectorAll('.step').forEach(step => {
                step.classList.remove('active', 'completed');
            });
            
            // Mark previous steps as completed
            for (let i = 1; i < stepNumber; i++) {
                document.getElementById(`step${i}`).classList.add('completed');
            }
            
            // Mark current step as active
            document.getElementById(`step${stepNumber}`).classList.add('active');
            
            currentStep = stepNumber;
        }
        
        function updateReviewInformation() {
            document.getElementById('reviewName').textContent = 
                `${document.getElementById('firstName').value} ${document.getElementById('lastName').value}`;
            
            const dob = new Date(document.getElementById('dob').value);
            document.getElementById('reviewDOB').textContent = 
                dob.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
            
            document.getElementById('reviewEmail').textContent = 
                document.getElementById('registerEmail').value;
            
            const countrySelect = document.getElementById('country');
            document.getElementById('reviewCountry').textContent = 
                countrySelect.options[countrySelect.selectedIndex].text;
        }
        
        function updatePasswordStrength() {
            const password = document.getElementById('registerPassword').value;
            const strengthBar = document.getElementById('passwordStrengthBar');
            const strengthText = document.getElementById('passwordStrengthText');
            
            let strength = 0;
            let text = 'None';
            let color = '#e9ecef';
            
            if (password.length >= 8) strength += 25;
            if (/[A-Z]/.test(password)) strength += 25;
            if (/[0-9]/.test(password)) strength += 25;
            if (/[^A-Za-z0-9]/.test(password)) strength += 25;
            
            if (strength >= 75) {
                text = 'Strong';
                color = '#4ade80';
            } else if (strength >= 50) {
                text = 'Good';
                color = '#f59e0b';
            } else if (strength >= 25) {
                text = 'Weak';
                color = '#ef4444';
            } else {
                text = 'None';
                color = '#e9ecef';
            }
            
            if (strengthBar) {
                strengthBar.style.width = `${strength}%`;
                strengthBar.style.backgroundColor = color;
                strengthText.textContent = `Password strength: ${text}`;
                strengthText.style.color = color;
            }
        }
        
        // Validation helper functions
        function validateEmail(email) {
            const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return re.test(email);
        }
        
        function validatePassword(password, isRegistration = false) {
            if (isRegistration) {
                return password.length >= 8 && /[A-Za-z]/.test(password) && /[0-9]/.test(password);
            }
            return password.length >= 6;
        }
        
        function showError(elementId, message) {
            const errorElement = document.getElementById(elementId);
            if (errorElement) {
                errorElement.textContent = message;
                errorElement.style.display = 'block';
                const input = errorElement.previousElementSibling;
                if (input && input.classList.contains('form-control')) {
                    input.classList.add('error');
                }
            }
        }
        
        function hideError(elementId) {
            const errorElement = document.getElementById(elementId);
            if (errorElement) {
                errorElement.style.display = 'none';
                const input = errorElement.previousElementSibling;
                if (input && input.classList.contains('form-control')) {
                    input.classList.remove('error');
                }
            }
        }
        
        function resetLoginForm() {
            document.getElementById('loginForm').reset();
            hideError('loginEmailError');
            hideError('loginPasswordError');
        }
        
        function resetRegistrationForm() {
            document.getElementById('registerForm').reset();
            goToStep(1);
            
            // Reset all error messages
            document.querySelectorAll('.error-message').forEach(error => {
                error.style.display = 'none';
            });
            
            // Reset all error borders
            document.querySelectorAll('.form-control').forEach(input => {
                input.classList.remove('error');
            });
            
            // Reset password strength
            updatePasswordStrength();
        }
        
        function resetForgotPasswordForm() {
            document.getElementById('forgotPasswordForm').reset();
            hideError('forgotEmailError');
        }
        <?php endif; ?>
        
        <?php if ($isLoggedIn): ?>
        // Dashboard JavaScript
        
        // Logout button
        document.getElementById('logoutBtn')?.addEventListener('click', handleLogout);
        
        // Add interactivity to navigation links
        const navLinks = document.querySelectorAll('.nav-link');
        const buttons = document.querySelectorAll('.active-button');
        
        // Function to handle navigation link clicks
        function handleNavClick(e) {
            // Remove active class from all nav links
            navLinks.forEach(link => {
                link.classList.remove('active');
            });
            
            // Add active class to clicked link
            this.classList.add('active');
            
            // In a real application, you would load content here based on the link
            const linkText = this.querySelector('span').textContent;
            console.log(`Navigating to: ${linkText}`);
            
            // Prevent default
            e.preventDefault();
        }
        
        // Add click event to all navigation links
        navLinks.forEach(link => {
            link.addEventListener('click', handleNavClick);
        });
        
        // Add interactive effects to all buttons
        buttons.forEach(button => {
            button.addEventListener('click', function(e) {
                // Add a ripple effect
                const ripple = document.createElement('span');
                const rect = this.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const x = e.clientX - rect.left - size / 2;
                const y = e.clientY - rect.top - size / 2;
                
                ripple.style.cssText = `
                    position: absolute;
                    border-radius: 50%;
                    background: rgba(255, 255, 255, 0.7);
                    transform: scale(0);
                    animation: ripple-animation 0.6s linear;
                    width: ${size}px;
                    height: ${size}px;
                    top: ${y}px;
                    left: ${x}px;
                    pointer-events: none;
                `;
                
                this.appendChild(ripple);
                
                // Remove ripple element after animation
                setTimeout(() => {
                    ripple.remove();
                }, 600);
                
                // For demo purposes, log the button action
                const buttonText = this.textContent.trim() || this.querySelector('span')?.textContent || 'Button';
                console.log(`Button clicked: ${buttonText}`);
                
                // Prevent default for links
                if(this.getAttribute('href') && this.getAttribute('href').startsWith('#')) {
                    e.preventDefault();
                }
            });
        });
        
        // Animation for progress bar
        const progressFill = document.querySelector('.progress-fill');
        setTimeout(() => {
            if (progressFill) {
                progressFill.style.width = '65%';
            }
        }, 300);
        
        // Animation for cards on load
        const cards = document.querySelectorAll('.card, .course-card');
        cards.forEach((card, index) => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(20px)';
            
            setTimeout(() => {
                card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                card.style.opacity = '1';
                card.style.transform = 'translateY(0)';
            }, 100 + index * 100);
        });
        
        // Function to enroll in a course
        async function enrollInCourse(courseId) {
            try {
                const formData = new FormData();
                formData.append('action', 'enroll');
                formData.append('courseId', courseId);
                
                const response = await fetch('', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showNotification('Successfully enrolled in course!');
                    // Reload page to update dashboard
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    showNotification(result.message, 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showNotification('An error occurred. Please try again.', 'error');
            }
        }
        
        // Function to continue course
        function continueCourse(courseId) {
            showNotification(`Continuing course ID: ${courseId}`);
            // In a real app, redirect to course player page
        }
        
        // Function to load dashboard data via AJAX
        async function loadDashboardData() {
            showNotification('Refreshing dashboard data...');
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        }
        
        // Logout function
        async function handleLogout() {
            try {
                const formData = new FormData();
                formData.append('action', 'logout');
                
                const response = await fetch('', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showNotification('You have been successfully logged out.');
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                }
            } catch (error) {
                console.error('Error:', error);
            }
        }
        <?php endif; ?>
        
        // Notification system (shared)
        function showNotification(message, type = 'success') {
            // Create a notification element
            const notification = document.createElement('div');
            notification.textContent = message;
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background-color: ${type === 'success' ? 'var(--success-color)' : 'var(--danger-color)'};
                color: white;
                padding: 15px 20px;
                border-radius: 6px;
                box-shadow: var(--shadow);
                z-index: 1000;
                font-weight: 600;
                animation: slideIn 0.3s ease;
            `;
            
            document.body.appendChild(notification);
            
            // Remove notification after 3 seconds
            setTimeout(() => {
                notification.style.animation = 'slideOut 0.3s ease';
                setTimeout(() => {
                    document.body.removeChild(notification);
                }, 300);
            }, 3000);
        }
        
        
        // Add CSS animations
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideIn {
                from {
                    transform: translateX(100%);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
            
            @keyframes slideOut {
                from {
                    transform: translateX(0);
                    opacity: 1;
                }
                to {
                    transform: translateX(100%);
                    opacity: 0;
                }
            }
            
            @keyframes ripple-animation {
                to {
                    transform: scale(4);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>
<?php
// Helper function for PHP to get course icon
function getCourseIcon($category) {
    $icons = [
        'Computer Science' => 'code',
        'Mathematics' => 'calculator',
        'Languages' => 'language',
        'Science' => 'flask',
        'Arts' => 'palette',
        'Business' => 'chart-line'
    ];
    return $icons[$category] ?? 'book';
}
?>