# Assessment rollout: 2027 Semester 1

All batches use the new scheme from academic year 2027, Semester 1 onward.
The assignment/report academic period selects the scheme, not today's date or
an administrator's saved toggle. Earlier periods keep the existing report layout
and grading. No historical marks are migrated or reweighted.

| Workbook category | Raw maximum | Contribution to final mark |
| --- | ---: | ---: |
| Individual Class Assessment | From workbook | Part of combined CA |
| Mid-Semester Assessment | From workbook | Part of combined CA |
| Practical/Portfolio | From workbook | Part of combined CA |
| Group Projects | From workbook | Part of combined CA |
| End-of-Term Examination | From workbook | Scaled to 40 |

Continuous assessment = sum of the four earned marks / sum of their four maxima × 60.
The combined maximum is not fixed at 80 and an individual maximum may exceed 100.
Examination = earned mark / exam maximum × 40. Raw inputs preserve up to four
decimal places (maximum 999999.9999 per workbook). CA and exam are rounded to two
decimal places, then added. These are ratios of combined totals, not an equal
average of four percentages. Final results require exactly one active, valid row
for each component, with a positive maximum and earned score between zero and that maximum.
Missing, duplicate, legacy-mixed or incorrectly weighted rows produce Incomplete.
Zero is a valid recorded score, distinct from a missing score.

## Teacher workflow

1. Set up the 2027 subject assignment, semester registration and course registrations.
2. Open CBE Upload from the teacher's score-entry page. Select the assignment and category.
3. Upload the original `.xlsm` or `.xlsx` workbook (maximum 10 MB).
4. Review student matches and explicitly confirm the subject, class, year,
   semester and category. Source SID/MID/TID codes do not determine these settings.
5. Resolve ambiguous names manually; fuzzy suggestions are not preselected for saving.
   Each source row must map to a different eligible student.
6. Save and repeat for the other four categories. Confirmed assessment references
   are retained for later matching; conflicting references stop the transaction.

Active components already present are skipped, never overwritten. To correct an
import, reopen the assessment through the existing approval workflow if locked,
remove the incorrect component through the authorized score-management workflow,
and upload the corrected workbook. Old inline mark-edit forms cannot change CBE
scores without the import checks. Historical score entry remains available.

## Reports

The terminal preview and PDF show the four raw scores/maxima, CA /60,
examination /40, total /100, subject GPA /4 and final grade. Subject GPA means
the grade points used in the supplied transcript (A1 4.0, B2 3.5, etc.).
Registered subjects appear even before their first mark is uploaded. The transcript
shows CA /60, exam /40, total, grade and grade points. It withholds averages when
any included result is incomplete. Multiple assignments for the same subject need
review and cannot silently replace each other.

New-period positions retain the existing total-score ranking policy. Class and
batch ranks are withheld until every registered candidate in that cohort has
complete results. Equal totals share a rank. This does not implement the separate
proposal about fairness between eight- and nine-subject students.

Credits and cumulative GPA are deliberately not calculated: the school's credit
allocation and cumulative GPA formula have not yet been supplied. The implemented
grade-point scale is the one agreed from the supplied transcript, not a claim
about all WAEC grading policies.

## Deployment and verification

Deploy all files in this assessment change together, including the shared helper,
upload page, transcript, report helpers, school-data page and legacy-entry guards.
Do not deploy only the report template.

PHP requires mysqli, ZIP and the XML support used by SimpleXLSX. InnoDB is required
for `tblmark`, `tblsystemuser` and the new import audit table. The uploader checks
the engines before saving; it does not convert school tables automatically.
The existing reference-column initializer needs ALTER permission on its first use.
The first confirmed import creates `tblcbeimportaudit` with CREATE permission.
It retains file name/hash, source reference, raw mark/maximum, component weight,
teacher and timestamp. Marks, mappings and audit records save in one transaction.
After each import, audited weighted marks are refreshed using the actual combined
maximum. Until all four assessments arrive, stored CA contributions are zero but
reports show Pending/Incomplete rather than grading those placeholders as zero.
The raw audit remains authoritative. A rounding remainder is allocated to a CA
component so SUM(mark) agrees with the rounded CA total.

Older fixed-weight CBE rows without raw audits can still be read using their
original maxima. They cannot be mixed with new uploads until their original
workbooks are reimported through the correction workflow; the application will
not guess new maxima for them. This restriction does not affect pre-2027 reports.

Run from the project directory:

```
php tests/assessment-2027-regression.php
php tests/assessment-2027-db.php
```

The database test uses temporary tables and synthetic students; it never changes
persistent marks or schema. It tests complete/incomplete PDFs, ranking, identity
conflicts, rollback and the legacy layout/grade at a boundary where the scales differ.

Before live use, test an authenticated teacher upload in a staging copy, review
the preview, save all five workbooks, print the new report, and reprint an older
report. Local tests do not verify Hostinger's database permissions or browser sessions.
