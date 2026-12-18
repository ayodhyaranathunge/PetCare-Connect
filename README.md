# 🐾 PetCare Connect

**Pet Adoption and Animal Rescue Management System**

PetCare Connect is a web-based platform designed to connect people with pets available for adoption and support animal rescue activities. It provides a centralized platform where users can discover pets, submit adoption requests, report animals in need of rescue, and communicate with pet owners.

The system also provides an administrative dashboard to manage users, pets, adoption requests, rescue reports, and platform activities.

---

## 📌 About the Project

PetCare Connect aims to make pet adoption and animal rescue activities easier, more organized, and accessible through a single web application.

The platform allows users to browse available pets, save their favourite pets, request adoptions, submit pets for adoption, and report animals that need assistance.

Administrators can manage platform activities through a dedicated dashboard, including reviewing pet submissions and managing adoption requests and rescue reports.

---

## ✨ Main Features

### 👤 User Management
- User Registration and Login
- Google Authentication
- User Profile Management
- Profile Image Management

### 🐶 Pet Adoption
- Browse Available Pets
- Search and Filter Pets
- View Pet Details
- Submit Pets for Adoption
- Admin Pet Approval System
- Submit Adoption Requests
- Track Adoption Request Status
- Save and Unsave Favourite Pets

### 🚨 Animal Rescue
- Submit Animal Rescue Reports
- Upload Rescue Images
- View Rescue Report Information
- Manage Rescue Reports through the Admin Dashboard

### 💬 Pet Owner Messaging
- Send Messages to Pet Owners
- Communicate Within the Platform
- View Owner Replies

### 📊 Admin Dashboard
- View Total Users
- View Total Pets
- Manage Adoption Requests
- Manage Saved Pets Statistics
- Manage Rescue Reports
- Review Pending Pet Approvals
- Approve or Reject Pet Submissions
- Approve or Reject Adoption Requests
- Reports and Analytics

---

## 🛠️ Technologies Used

| Technology | Purpose |
|---|---|
| PHP | Backend Development |
| MySQL | Database Management |
| HTML5 | Page Structure |
| CSS3 | Styling and Layout |
| JavaScript | Client-side Functionality |
| Font Awesome | Icons |
| Google OAuth | Google Authentication |
| Composer | PHP Dependency Management |
| XAMPP | Local Development Environment |
| Git and GitHub | Version Control |

---

## 💻 System Requirements

- Windows / Linux Operating System
- XAMPP
- PHP 8.2 or later
- MySQL
- Composer
- Modern Web Browser
- Internet Connection (for Google Authentication)

---

## ⚙️ Installation and Setup

Follow these steps to run PetCare Connect locally.

### 1. Clone the Repository

```bash
git clone https://github.com/ayodhyaranathunge/PetCare-Connect.git
```

### 2. Move the Project

Copy or move the project folder into the XAMPP `htdocs` directory.

Example:

```text
C:\xampp\htdocs\PetCareConnect
```

### 3. Start XAMPP

Open XAMPP Control Panel and start:

- Apache
- MySQL

### 4. Create the Database

1. Open phpMyAdmin.
2. Create a new MySQL database for PetCare Connect.
3. Import the SQL file from the `database` folder.
4. Execute the import.

### 5. Configure Database Connection

Open:

```text
config/db.php
```

Update the database connection details according to your local MySQL configuration.

### 6. Configure Google Authentication

If you want to use Google Login, configure your own Google OAuth credentials in:

```text
config/google_config.php
```

Use your own Google OAuth Client ID and Client Secret.

### 7. Install Composer Dependencies

Open the project directory in the terminal and run:

```bash
composer install
```

### 8. Run the Application

Open your browser and visit:

```text
http://localhost/PetCareConnect/
```

---

## 🗂️ Project Structure

```text
PetCareConnect/
│
├── admin/
├── assets/
│   ├── css/
│   ├── js/
│   └── images/
│       └── pets/
│
├── config/
│   ├── db.php
│   └── google_config.php
│
├── database/
│   └── petcare_connect (1).sql
│
├── screenshots/
│
├── vendor/
│
├── index.php
├── login.php
├── register.php
├── pets.php
├── dashboard.php
├── rescue.php
├── profile.php
├── README.md
└── composer.json
```

*Note: This is a simplified overview of the project structure. Some files and folders may differ depending on the latest project updates.*

---

## 🔐 Security Notes

- Database credentials are not included in the public repository.
- Google OAuth credentials should be configured locally.
- Never upload passwords, API keys, or private credentials to GitHub.
- User authentication and session management are used to protect user accounts.
- CSRF protection is implemented for relevant form submissions.

---

## 📸 Project Screenshots

Explore the main interfaces and features of PetCare Connect.

### 🏠 Home Page

![Home Page](screenshots/Home%20page.png)

### 🔐 Login and Signup

![Login and Signup](screenshots/Login%20%26%20Signup.png)

### 🐾 Find Pets

![Find Pets](screenshots/Find%20petspage.png)

### 🐶 Add New Pet

![Add New Pet](screenshots/Ad%20New%20Petpage.png)

### 🚨 Animal Rescue Page

![Rescue Page](screenshots/Rescue%20page.png)

### 👤 User Dashboard

![User Dashboard](screenshots/User%20Dashboard.png)

### 🛠️ Admin Dashboard

![Admin Dashboard](screenshots/Admin%20Dashboardpage.png)

### 🧑 User Profile

![Profile Page](screenshots/Profile%20page.png)

---

## 🚀 Future Improvements

- Enhanced Pet Recommendation Features
- Improved Messaging and Notification System
- Advanced Reports and Analytics
- Additional User Experience Improvements

---

## 📌 Project Status

**Under Development**

---

## 👩‍💻 Author

Developed as an academic project.

**Project Name:** PetCare Connect  
**Repository:** [PetCare Connect on GitHub](https://github.com/ayodhyaranathunge/PetCare-Connect.git)