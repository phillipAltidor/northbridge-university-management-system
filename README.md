# Northbridge University Management System

A full stack university management platform with separate portals for students, faculty, administrators, and statistics staff. It handles course registration, advising, degree audits, transcripts, grading, attendance, and master scheduling.

Built as an academic team project for Systems Design & Implementation at SUNY Old Westbury. I was the lead full stack developer; a teammate designed the visual theme.

## Live demo

https://18.224.254.216

Northbridge University is fictional. Every student, faculty member, and record in the demo is invented. Choose the matching portal on the login page and sign in with any account below.

| Portal | Account | Email | Password |
|---|---|---|---|
| Student | Undergraduate, Year 4 | joshua.rivera@northbridge.edu | Joshua0901n! |
| Student | Undergraduate, Year 1 | liam.walker@northbridge.edu | Liam0001nbn! |
| Student | Master's, Year 1 | avery.cole@northbridge.edu | Avery1201nb! |
| Faculty | Computer Science | kevin.baptiste2@northbridge.edu | Kevin0001nb! |
| Faculty | Business | malcolm.allen@northbridge.edu | Malcolm0006! |
| Faculty | Mathematics | casey.hall@northbridge.edu | Casey0011nb! |
| Admin | Write access | ariana.augustin@northbridge.edu | Ariana0001n! |
| Admin | Write access | rachel.robinson@northbridge.edu | Rachel0002n! |
| Admin | Read only | rachel.sandoval@northbridge.edu | Rachel0027n! |
| Statistics staff | | eric.jones2@northbridge.edu | Eric0001nbn! |
| Statistics staff | | mason.gonzalez@northbridge.edu | Mason0002nb! |
| Statistics staff | | rachel.scott@northbridge.edu | Rachel0003n! |

## Features

| Portal | What you can do |
|---|---|
| **Student** | Register for and drop courses, view schedule, run a degree audit, view transcript and GPA, see holds and advisor |
| **Faculty** | View rosters, take attendance, enter and correct grades, see advisees |
| **Admin** | Manage users, courses, sections, rooms, the master schedule, prerequisites, and programs |
| **Statistics staff** | View enrollment and academic reports |

## How it works

- **Database:** MySQL schema of 100 tables with 227 foreign keys, 32 CHECK constraints, and 30 triggers that enforce seat counts and protect audit records.
- **Registration:** more than 20 rules are checked before enrollment, including prerequisites with minimum grades, holds, credit limits, time conflicts, and lecture and lab pairing. Transactions with row locks (`SELECT ... FOR UPDATE`) stop two students from taking the last seat.
- **Degree audit:** assigns completed courses to program requirements and calculates GPA.
- **Security:** access control by user role, hashed passwords, CSRF tokens, account lockout after three failed attempts, expiring emailed reset codes, and least privilege MySQL grants.
- **Testing:** automated tests for attendance scheduling (44 passing assertions).

## Tech stack

PHP 8, MySQL 8, JavaScript, HTML/CSS, PDO, PHPMailer, nginx, AWS EC2 (Ubuntu)

## Project structure

| Folder | Purpose |
|---|---|
| `student/`, `faculty/`, `admin/`, `statistics/` | Pages for each portal |
| `includes/` | Shared logic: authentication, registration, degree audit, grading |
| `database/` | SQL migrations and database permission scripts |
| `deploy/` | Empty database schema and server configuration templates |
| `assets/` | Stylesheets, JavaScript, and images |
| `tests/` | Automated test scripts |

## Setup

Requirements: PHP 8.1+, MySQL 8, and Composer.

```bash
composer install
cp .env.example .env    # then fill in your database settings
mysql -u your_user -p your_database < deploy/schema151.sql
php -S localhost:8000
```

The schema file creates empty tables. Demo data is not included in this repository.

## Notes

- The login accepts passwords stored as plain text as a fallback for seeded demo accounts. A production system would store only hashed passwords.
- No secrets are stored in the code. `.env` is ignored by git.
