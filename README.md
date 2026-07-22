# IPCR Redesign — Implementation Guide

## What Changed & Why

### ❌ Removed: SA Category Dropdown
The "Select Strategic Activity" dropdown in **Manage Requirements / Add Deadline** has been removed entirely.  
Requirements are now **hard-mapped** to their SA (SA1a, SA1b, SA2a, SA4a–d, SA5a) via code — no user selection needed.

### ✅ New: Q / E / T Per-Requirement Scoring
Rating is no longer based on a weighted completion/on-time percentage per SA category.  
Each requirement is now scored on three dimensions:

| Dimension | Meaning | Source |
|-----------|---------|--------|
| **Quality (Q)** | Completeness, alignment, accuracy | Manual (admin enters 1–5) |
| **Efficiency (E)** | % of required submissions completed | Auto-calculated from submission count ÷ course load |
| **Timeliness (T)** | How early/late the submission was | Auto-calculated from submission date vs. semester dates |

Average per requirement = (Q + E + T) / 3

---

## System Scope — Requirements Covered

Only these requirements are tracked (mapped to the SA letter specified):

| Requirement | SA | Sub-activity |
|---|---|---|
| Course Syllabus | SA1 | SA1a — Syllabus Preparation |
| Instructional Materials (Modules) | SA1 | SA1b — Teaching Guides / IM |
| Faculty Individual Load | SA2 | SA2a — LMS / Classroom Structure |
| Faculty Profile | SA2 | SA2a — LMS / Classroom Structure |
| Midterm Exams | SA4 | SA4a — Exam Preparation |
| Final Exams | SA4 | SA4a — Exam Preparation |
| TOS - Midterm | SA4 | SA4b — Table of Specification |
| TOS - Final | SA4 | SA4b — Table of Specification |
| Item Analysis | SA4 | SA4c — Item Analysis |
| Grade Sheets | SA4 | SA4d — Grade Sheets |
| Sample Student Projects | SA4 | SA4d — Student Projects |
| Flag Raising Attendance | SA5 | SA5a — Flag Raising (auto) |

**Not in scope:** Faculty Evaluation (SA3 — handled manually via classroom observation)

---

## Timeliness Auto-Calculation Rules

The system needs **semester key dates** to auto-calculate T scores. Set these in `semester_dates_settings.php`.

### Opening of Classes (OOC) — applies to: Course Syllabus, Faculty Profile, Faculty Load
| Stars | Condition |
|-------|-----------|
| ⭐⭐⭐⭐⭐ 5 | Submitted ≥4 days BEFORE Opening of Classes |
| ⭐⭐⭐⭐ 4 | Submitted 1–3 days before OOC |
| ⭐⭐⭐ 3 | Submitted ON OOC day |
| ⭐⭐ 2 | Submitted 1–3 days AFTER OOC |
| ⭐ 1 | Submitted ≥4 days after OOC |

> **How the system knows OOC:** Admin sets it once per semester in `semester_dates_settings.php`. The date is stored in `settings.semester_dates` as JSON.

### Exam (COE) — applies to: Midterm Exams, Final Exams, TOS-Midterm, TOS-Final
| Stars | Condition |
|-------|-----------|
| ⭐⭐⭐⭐⭐ 5 | Submitted ≥7 days before exam |
| ⭐⭐⭐⭐ 4 | 5–6 days before |
| ⭐⭐⭐ 3 | 3–4 days before |
| ⭐⭐ 2 | 2 days before |
| ⭐ 1 | 1 day before or day of exam |

### Item Analysis (post-exam)
| Stars | Condition |
|-------|-----------|
| ⭐⭐⭐⭐⭐ 5 | ≤15 days after final exam |
| ⭐⭐⭐⭐ 4 | 16–17 days |
| ⭐⭐⭐ 3 | 18–19 days |
| ⭐⭐ 2 | 20–21 days |
| ⭐ 1 | ≥22 days |

### Grade Sheets (post-exam)
| Stars | Condition |
|-------|-----------|
| ⭐⭐⭐⭐⭐ 5 | ≤8 days after final exam |
| ⭐⭐⭐⭐ 4 | 9 days |
| ⭐⭐⭐ 3 | 10 days |
| ⭐⭐ 2 | 11 days |
| ⭐ 1 | 12 days |
| 0 | >12 days |

### Instructional Materials — T = Revision Count (entered manually)
| Stars | Condition |
|-------|-----------|
| ⭐⭐⭐⭐⭐ 5 | No revision required |
| ⭐⭐⭐⭐ 4 | Revised once |
| ⭐⭐⭐ 3 | Revised twice |
| ⭐⭐ 2 | Revised 3 times |
| ⭐ 1 | Revised 4+ times |

### Sample Student Projects
| Stars | Condition |
|-------|-----------|
| ⭐⭐⭐⭐⭐ 5 | Before end of semester |
| ⭐⭐⭐⭐ 4 | On last day of semester |
| ⭐⭐⭐ 3 | 1–3 days after semester end |
| ⭐⭐ 2 | 4–7 days after |
| ⭐ 1 | >7 days after |

### Flag Raising — E only (Q and T are N/A, fully auto)
| Stars | Attendance % |
|-------|-------------|
| ⭐⭐⭐⭐⭐ 5 | 95–100% |
| ⭐⭐⭐⭐ 4 | 76–94% |
| ⭐⭐⭐ 3 | 70–75% |
| ⭐⭐ 2 | 50–69% |
| ⭐ 1 | <50% |

---

## Files in This Package

| File | Purpose |
|------|---------|
| `01_migration.sql` | Run once on your DB: adds columns, creates `ipcr_ratings` table, seeds requirement_library |
| `ipcr_rating_helper.php` | Core helper: SA map, timeliness/efficiency calculators, final score calculator |
| `ipcr_rate.php` | **New page** — admin enters Q scores, sees auto E/T, saves IPCR ratings per faculty |
| `semester_dates_settings.php` | **New settings page** — admin sets OOC, exam dates, end-of-semester |
| `add_requirement_to_library.php` | Replacement — auto-maps SA from requirement name, no category dropdown |
| `add_deadline_patch.js` | Instructions + JS code to patch `add_deadline.php` (remove dropdown, show SA badge) |

---

## Installation Steps

1. **Backup your database** before running the migration.

2. **Run the SQL migration:**
   ```
   mysql -u root -p cte_system < 01_migration.sql
   ```

3. **Copy PHP files** to your project root (same folder as `add_deadline.php`):
   - `ipcr_rating_helper.php`
   - `ipcr_rate.php`
   - `semester_dates_settings.php`
   - Replace `add_requirement_to_library.php`

4. **Patch `add_deadline.php`** following the instructions in `add_deadline_patch.js`:
   - Remove the `<select id="new-req-category">` element and its options
   - Remove the `if (!category)` validation alert
   - Remove `formData.append('category', ...)` lines
   - Update `renderLibraryItem()` to use `SA_DISPLAY` map from the patch file
   - Remove the edit modal's category `<select>`

5. **Set semester dates** (REQUIRED for auto-timeliness to work):
   - Log in as admin
   - Go to `semester_dates_settings.php`
   - Enter Opening of Classes, Midterm Exam Date, Final Exam Date, End of Semester

6. **Link to IPCR Rating page** from `faculty_details.php` or `rating.php`:
   ```html
   <a href="ipcr_rate.php?faculty_id=<?= $faculty_id ?>">View IPCR Rating</a>
   ```

---

## Final Rating Scale

| Score | Performance Level |
|-------|------------------|
| 4.21–5.00 | Outstanding |
| 3.41–4.20 | Very Satisfactory |
| 2.61–3.40 | Satisfactory |
| 1.81–2.60 | Unsatisfactory |
| 1.00–1.80 | Poor |

**Formula:**  
1. Average Q+E+T per requirement → requirement score  
2. Average requirement scores per SA → SA score  
3. Weighted average of SA scores → final rating  
   - SA1: 15%, SA2: 15%, SA4: 15%, SA5: 2% (normalized to weight of SAs present)
