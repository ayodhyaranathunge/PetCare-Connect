# PetCare Connect 🐾

A web-based platform for pet adoption, animal rescue reporting, and pet management.

## About the Project

PetCare Connect is a web application developed to help people find pets for adoption and report animals that need rescue. The platform also provides tools for administrators to manage pets, adoption requests, and rescue reports.

## Main Features

- User Registration and Login
- Google Authentication
- Browse and Search Available Pets
- Pet Adoption Requests
- Save Favourite Pets
- Submit Pets for Adoption
- Animal Rescue Reporting
- Pet Owner Messaging
- User Profile Management
- Admin Dashboard
- Pet Approval Management
- Adoption Request Management
- Rescue Report Management
- Admin Reports and Analytics

## Technologies Used

- PHP
- MySQL
- HTML
- CSS
- JavaScript
- Bootstrap / Font Awesome (where used)
- Google OAuth
- Composer

## Requirements

- XAMPP
- PHP 8.2 or later
- MySQL
- Composer
- Web browser

## Installation and Setup

1. Clone or download this repository.
2. Place the project folder inside the XAMPP `htdocs` directory.
3. Start Apache and MySQL using XAMPP.
4. Create a MySQL database for the project.
5. Import the project database SQL file using phpMyAdmin.
6. Configure your local database connection in `config/db.php`.
7. Configure Google OAuth credentials in `config/google_config.php` if Google Login is required.
8. Install Composer dependencies by running:

   ```bash
   composer install
   ```

9. Open the project in your browser:

   `http://localhost/PetCareConnect/`

## Security Notes

- Database credentials and Google OAuth secrets are not included in this public repository.
- Configure your own local credentials before running the application.
- Do not upload passwords, API secrets, or personal user data.

## Project Status

Under Development.

## Author

Developed as an academic project.