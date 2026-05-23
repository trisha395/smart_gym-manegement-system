-- Smart Gym Management System Database
-- XAMPP Compatible MySQL
CREATE DATABASE IF NOT EXISTS smart_gym;
USE smart_gym;
-- Users Table (Admin and Members)
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'member') DEFAULT 'member',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- Members Table
CREATE TABLE IF NOT EXISTS members (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL UNIQUE,
    age INT,
    gender ENUM('Male', 'Female', 'Other'),
    phone VARCHAR(20),
    membership_type ENUM('Basic', 'Premium', 'Elite') DEFAULT 'Basic',
    start_date DATE NOT NULL,
    expiry_date DATE NOT NULL,
    status ENUM('Active', 'Inactive', 'Expired') DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- Workout Plans Table
CREATE TABLE IF NOT EXISTS workout_plans (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    exercises JSON,
    sets INT DEFAULT 3,
    reps INT DEFAULT 10,
    duration_days INT DEFAULT 30,
    assigned_to INT,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE
    SET NULL,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- Diet Plans Table
CREATE TABLE IF NOT EXISTS diet_plans (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    meals JSON,
    calories INT DEFAULT 2000,
    assigned_to INT,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE
    SET NULL,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- Attendance Table
CREATE TABLE IF NOT EXISTS attendance (
    id INT PRIMARY KEY AUTO_INCREMENT,
    member_id INT NOT NULL,
    check_in_time DATETIME NOT NULL,
    check_out_time DATETIME,
    check_in_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX (member_id, check_in_date)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- Payments Table
CREATE TABLE IF NOT EXISTS payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    member_id INT NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    payment_date DATE NOT NULL,
    due_date DATE,
    status ENUM('Paid', 'Pending', 'Overdue') DEFAULT 'Pending',
    payment_method VARCHAR(50),
    notes TEXT,
    duration_months INT DEFAULT 1,
    description VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- Progress Tracker Table
CREATE TABLE IF NOT EXISTS progress (
    id INT PRIMARY KEY AUTO_INCREMENT,
    member_id INT NOT NULL,
    weight DECIMAL(5, 2),
    bmi DECIMAL(5, 2),
    photo_path VARCHAR(255),
    notes TEXT,
    date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- Admin Activity Log Table
CREATE TABLE IF NOT EXISTS activity_log (
    id INT PRIMARY KEY AUTO_INCREMENT,
    admin_id INT NOT NULL,
    action VARCHAR(255) NOT NULL,
    description TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- Sample Admin User (password: admin123)
INSERT INTO users (name, email, password, role)
VALUES (
        'Admin User',
        'admin@smartgym.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'admin'
    );
-- Sample Member Users (password: member123 for all)
-- NOTE: If member login fails with "Invalid email or password", run setup_passwords.php once in browser.
INSERT INTO users (name, email, password, role)
VALUES (
        'John Doe',
        'john@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Jane Smith',
        'jane@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Mike Johnson',
        'mike@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    );
-- Sample Member Records
INSERT INTO members (
        user_id,
        age,
        gender,
        phone,
        membership_type,
        start_date,
        expiry_date,
        status
    )
VALUES (
        2,
        28,
        'Male',
        '9876543210',
        'Premium',
        '2025-09-01',
        '2026-09-01',
        'Active'
    ),
    (
        3,
        25,
        'Female',
        '9876543211',
        'Elite',
        '2025-10-01',
        '2026-10-01',
        'Active'
    ),
    (
        4,
        35,
        'Male',
        '9876543212',
        'Basic',
        '2025-11-01',
        '2026-05-01',
        'Active'
    );
-- Sample Workout Plans
INSERT INTO workout_plans (
        title,
        description,
        exercises,
        assigned_to,
        created_by
    )
VALUES (
        'Full Body Workout',
        'Complete full body workout routine',
        '["Bench Press", "Squats", "Deadlifts", "Rows", "Pull-ups"]',
        1,
        1
    ),
    (
        'Chest & Triceps',
        'Focus on chest and triceps development',
        '["Bench Press", "Dumbbell Flyes", "Tricep Dips", "Cable Crossover"]',
        2,
        1
    );
-- Sample Diet Plans
INSERT INTO diet_plans (
        title,
        description,
        meals,
        assigned_to,
        created_by
    )
VALUES (
        'High Protein Diet',
        'High protein diet for muscle building',
        '["Breakfast: Eggs, Oats", "Lunch: Chicken, Rice", "Dinner: Fish, Vegetables"]',
        1,
        1
    ),
    (
        'Low Carb Diet',
        'Low carb diet for weight loss',
        '["Breakfast: Greek Yogurt", "Lunch: Salad", "Dinner: Grilled Fish"]',
        2,
        1
    );
-- Sample Attendance Records
INSERT INTO attendance (
        member_id,
        check_in_time,
        check_out_time,
        check_in_date
    )
VALUES (
        1,
        '2026-02-14 06:30:00',
        '2026-02-14 08:00:00',
        '2026-02-14'
    ),
    (
        2,
        '2026-02-14 07:00:00',
        '2026-02-14 08:30:00',
        '2026-02-14'
    ),
    (
        3,
        '2026-02-14 17:00:00',
        '2026-02-14 18:30:00',
        '2026-02-14'
    ),
    (
        1,
        '2026-02-13 06:45:00',
        '2026-02-13 08:15:00',
        '2026-02-13'
    );
-- Sample Payments
INSERT INTO payments (
        member_id,
        amount,
        payment_date,
        due_date,
        status,
        payment_method
    )
VALUES (
        1,
        3000,
        '2026-02-10',
        '2026-03-10',
        'Paid',
        'Cash'
    ),
    (
        2,
        5000,
        '2026-02-01',
        '2026-03-01',
        'Paid',
        'Card'
    ),
    (
        3,
        2000,
        '2026-02-14',
        '2026-03-15',
        'Pending',
        NULL
    );
-- Sample Progress Records
INSERT INTO progress (member_id, weight, bmi, date)
VALUES (1, 75.50, 23.5, '2026-02-14'),
    (2, 62.00, 21.8, '2026-02-14'),
    (3, 82.00, 25.2, '2026-02-13');
-- Add 20 New Member Users
INSERT INTO users (name, email, password, role)
VALUES (
        'Rajesh Kumar',
        'rajesh.kumar@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Priya Singh',
        'priya.singh@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Amit Patel',
        'amit.patel@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Neha Gupta',
        'neha.gupta@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Sanjay Sharma',
        'sanjay.sharma@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Anjali Verma',
        'anjali.verma@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Vikram Singh',
        'vikram.singh@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Sakshi Reddy',
        'sakshi.reddy@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Rohit Yadav',
        'rohit.yadav@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Divya Nair',
        'divya.nair@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Arjun Kapoor',
        'arjun.kapoor@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Pooja Bhat',
        'pooja.bhat@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Nikhil Desai',
        'nikhil.desai@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Shreya Iyer',
        'shreya.iyer@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Ashok Menon',
        'ashok.menon@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Deepika Malhotra',
        'deepika.malhotra@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Karan Singhal',
        'karan.singhal@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Riya Chopra',
        'riya.chopra@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Varun Tiwari',
        'varun.tiwari@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    ),
    (
        'Megha Saxena',
        'megha.saxena@gmail.com',
        '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2',
        'member'
    );
-- Add 20 New Member Records
INSERT INTO members (
        user_id,
        age,
        gender,
        phone,
        membership_type,
        start_date,
        expiry_date,
        status
    )
VALUES (
        5,
        28,
        'Male',
        '9876543213',
        'Premium',
        '2025-08-01',
        '2026-08-01',
        'Active'
    ),
    (
        6,
        26,
        'Female',
        '9876543214',
        'Elite',
        '2025-09-15',
        '2026-09-15',
        'Active'
    ),
    (
        7,
        32,
        'Male',
        '9876543215',
        'Basic',
        '2025-10-20',
        '2026-04-20',
        'Active'
    ),
    (
        8,
        24,
        'Female',
        '9876543216',
        'Premium',
        '2025-11-01',
        '2026-11-01',
        'Active'
    ),
    (
        9,
        35,
        'Male',
        '9876543217',
        'Elite',
        '2025-07-10',
        '2027-07-10',
        'Active'
    ),
    (
        10,
        29,
        'Female',
        '9876543218',
        'Basic',
        '2025-12-01',
        '2026-06-01',
        'Active'
    ),
    (
        11,
        31,
        'Male',
        '9876543219',
        'Premium',
        '2025-09-05',
        '2026-09-05',
        'Active'
    ),
    (
        12,
        27,
        'Female',
        '9876543220',
        'Elite',
        '2025-10-10',
        '2026-10-10',
        'Active'
    ),
    (
        13,
        33,
        'Male',
        '9876543221',
        'Basic',
        '2025-11-15',
        '2026-05-15',
        'Active'
    ),
    (
        14,
        25,
        'Female',
        '9876543222',
        'Premium',
        '2025-12-20',
        '2026-12-20',
        'Active'
    ),
    (
        15,
        38,
        'Male',
        '9876543223',
        'Elite',
        '2025-08-25',
        '2026-08-25',
        'Active'
    ),
    (
        16,
        30,
        'Female',
        '9876543224',
        'Basic',
        '2025-09-30',
        '2026-03-30',
        'Active'
    ),
    (
        17,
        28,
        'Male',
        '9876543225',
        'Premium',
        '2025-10-05',
        '2026-10-05',
        'Active'
    ),
    (
        18,
        26,
        'Female',
        '9876543226',
        'Elite',
        '2025-11-10',
        '2026-11-10',
        'Active'
    ),
    (
        19,
        34,
        'Male',
        '9876543227',
        'Basic',
        '2025-12-05',
        '2026-06-05',
        'Active'
    ),
    (
        20,
        29,
        'Female',
        '9876543228',
        'Premium',
        '2025-08-15',
        '2026-08-15',
        'Active'
    ),
    (
        21,
        32,
        'Male',
        '9876543229',
        'Elite',
        '2025-09-20',
        '2026-09-20',
        'Active'
    ),
    (
        22,
        27,
        'Female',
        '9876543230',
        'Basic',
        '2025-10-25',
        '2026-04-25',
        'Active'
    ),
    (
        23,
        36,
        'Male',
        '9876543231',
        'Premium',
        '2025-11-30',
        '2026-11-30',
        'Active'
    ),
    (
        24,
        25,
        'Female',
        '9876543232',
        'Elite',
        '2025-12-10',
        '2026-12-10',
        'Active'
    );
-- Create Indexes for Better Performance
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_role ON users(role);
CREATE INDEX idx_members_user_id ON members(user_id);
CREATE INDEX idx_members_status ON members(status);
CREATE INDEX idx_attendance_member_id ON attendance(member_id);
CREATE INDEX idx_payments_member_id ON payments(member_id);
CREATE INDEX idx_progress_member_id ON progress(member_id);