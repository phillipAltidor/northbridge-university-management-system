# Northbridge: Full-Stack University System

A university system that turns academic policies into 20+ automated business rules. It has separate portals for students, faculty, administrators and statistics staff.

Built by a three-person team for Systems Design & Implementation at SUNY Old Westbury. I was the lead full stack developer; a teammate designed the visual theme. The university, people and records are fictional.

[Read the case study](https://phillipaltidor.github.io/northbridge.html) · [Open the live demo](https://18.224.254.216) · [Demo logins](#live-demo)

![Northbridge student portal with fictional student data](https://phillipaltidor.github.io/northbridge-student-portal.png)

## The problem

Every registration request has to follow many policies at once: holds, prerequisites, credit limits, seats and class times. Mistakes mean staff have to correct records by hand.

## Requirements

- 77 use cases that say what each type of user can and can't do
- Four user groups, each with its own portal and permissions
- A clear reason every time a registration request is rejected

## Business rules

| Area | Examples |
|---|---|
| Eligibility | Holds, academic level, prerequisites with minimum grades, classes already passed |
| Schedule | Time conflicts, registration dates, lecture and lab pairs |
| Capacity | Open seats, credit limits |

## Data model

MySQL, 100 tables, 227 foreign keys, 32 check constraints and 30 triggers. The full schema is in [`deploy/schema151.sql`](deploy/schema151.sql).

## Data quality and controls

- Read-only SQL checks find orphaned records, duplicates, mismatched grades and wrong seat counts ([`includes/database-integrity.php`](includes/database-integrity.php))
- Rules are checked again inside a locked transaction before anything is saved
- Change logs keep who changed a section, when, and the values before and after
- Unclear catalog rules are logged for review, and decisions are recorded with a date ([`database/staging/academic-alignment/rules/`](database/staging/academic-alignment/rules/))

## Reporting and privacy

Statistics staff can view enrollment and grade reports by course and department. Any breakdown with a group under five students is hidden, along with department totals that could reveal it.

## Testing

I tested the whole system by hand, including the registration rules. Automated tests cover attendance scheduling (44 passing assertions).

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
| Admin | Read only | rachel.sandoval@northbridge.edu | Rachel0027n! |
| Statistics staff | | eric.jones2@northbridge.edu | Eric0001nbn! |
| Statistics staff | | mason.gonzalez@northbridge.edu | Mason0002nb! |
| Statistics staff | | rachel.scott@northbridge.edu | Rachel0003n! |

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
