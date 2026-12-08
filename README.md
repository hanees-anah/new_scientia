# Scientia India — Pure HTML & PHP Website

> **"Transforming Businesses, Shaping Tomorrow...."**
> Guided by the core philosophy: *"Products are evolved, not built."*

Static HTML and PHP web platform for **Scientia Innovation Private Limited** (`scientiaindia.com`), aligned with the official `#00448C` Royal Sapphire Blue and `#F0A400` Warm Golden Amber brand palette.

---

## Project Structure

- `index.html` — Homepage (Hero with live Inquiry Form, ParentEye & Shree Khata showcase, Engineering Services, About & Executive Leadership, Contact section)
- `about.html` — Company overview, ethos, leadership profiles, timeline, and Bangalore/Cochin offices
- `services.html` — Core software engineering capabilities and contact section
- `products.html` — Detailed showcase of **ParentEye** (`https://parenteye.in`) and **Shree Khata** (`https://shreekhata.in/`)
- `work.html` — Deployed platforms and impact showcase
- `contact.html` — Direct contact form and Bangalore/Cochin facility details
- `submit-inquiry.php` — PHP 5.6+/7/8 server-side validation, protected inquiry logging (`inquiries/inquiries.jsonl`), and email dispatch (`support@scientiaindia.com`) supporting both AJAX JSON responses and direct HTML POST submissions
- `assets/css/style.css` — Precompiled production stylesheet
- `assets/js/main.js` — Mobile drawer, scroll header, real-time input validation, and progressive AJAX form submission
- `images/logo.png`, `images/icon.png` — Official Scientia brand logo and favicon

---

## Running Locally with PHP

```bash
php -S localhost:8000
```

Then visit `http://localhost:8000/index.html` in your browser.
