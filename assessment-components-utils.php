<?php
/* The modernized SHS 60/40 internal score distribution.
   A student's terminal mark per course per semester is built from six
   weighted components. Teachers upload one CBE export per component; each
   export is marked out of its own OverallScore, so at save time the mark is
   scaled to its weight. Because tblmark consumers (positions, class positions,
   report totals) compute SUM(mark), storing marks pre-scaled to their weights
   keeps every total, position, and average correct out of the box. */

if(!function_exists('cbe_assessment_components')){
    function cbe_assessment_components(){
        return array(
            'Individual Class Assessment' => array(
                'weight' => 10,
                'description' => 'Standard homework, class tasks, and quick quizzes.',
            ),
            'Group Classwork' => array(
                'weight' => 10,
                'description' => 'Collaborative in-class problem-solving exercises.',
            ),
            'Individual Practical/Portfolio' => array(
                'weight' => 10,
                'description' => 'Lab work, workshop projects, or compiled portfolios.',
            ),
            'Out-of-Class Group Projects' => array(
                'weight' => 10,
                'description' => 'Field assignments or cooperative research.',
            ),
            'Out-of-Class Individual Projects' => array(
                'weight' => 20,
                'description' => 'Independent research papers, creative builds, or case studies.',
            ),
            'End-of-Term Examination' => array(
                'weight' => 40,
                'description' => 'The formal, invigilated end-of-semester school test.',
            ),
        );
    }
}

if(!function_exists('cbe_component_weight')){
    function cbe_component_weight($componentType){
        $components = cbe_assessment_components();
        return isset($components[$componentType]) ? (float)$components[$componentType]['weight'] : 0;
    }
}

if(!function_exists('cbe_weighted_mark')){
    /* Scales a raw export mark to its component weight, preserving 2dp.
       17/30 on a 10-weight component becomes 5.67/10. */
    function cbe_weighted_mark($mark, $overall, $weight){
        $mark = (float)$mark;
        $overall = (float)$overall;
        $weight = (float)$weight;
        if($overall <= 0){
            return 0;
        }
        return round($mark / $overall * $weight, 2);
    }
}

if(!function_exists('cbe_waec_grade')){
    /* WAEC grade interpretation for a terminal percentage (0-100). */
    function cbe_waec_grade($percentage){
        $percentage = (float)$percentage;
        if($percentage >= 80){ return array('grade' => 'A1', 'remark' => 'EXCELLENT'); }
        if($percentage >= 70){ return array('grade' => 'B2', 'remark' => 'VERY GOOD'); }
        if($percentage >= 60){ return array('grade' => 'B3', 'remark' => 'GOOD'); }
        if($percentage >= 55){ return array('grade' => 'C4', 'remark' => 'CREDIT'); }
        if($percentage >= 50){ return array('grade' => 'C5', 'remark' => 'CREDIT'); }
        if($percentage >= 45){ return array('grade' => 'C6', 'remark' => 'CREDIT'); }
        if($percentage >= 40){ return array('grade' => 'D7', 'remark' => 'PASS'); }
        if($percentage >= 35){ return array('grade' => 'E8', 'remark' => 'PASS'); }
        return array('grade' => 'F9', 'remark' => 'FAIL');
    }
}

/* ------------------------------------------------------------------ */
/* Per-semester assessment scheme (legacy 30/70 vs CBE 60/40).        */
/* Stored as an `assessment_scheme` column on tblschoolinfo, which    */
/* already holds one row per batch + academic year + semester.        */
/* Existing rows default to 'legacy', so historical semesters are     */
/* preserved untouched; admins switch new semesters to 'cbe'.         */
/* ------------------------------------------------------------------ */

if(!function_exists('assessment_scheme_ensure_column')){
    function assessment_scheme_ensure_column($con){
        if(!function_exists('semester_registry_column_exists')){
            return;
        }
        if(!semester_registry_column_exists($con, 'tblschoolinfo', 'assessment_scheme')){
            @mysqli_query($con, "ALTER TABLE tblschoolinfo ADD COLUMN assessment_scheme VARCHAR(20) NOT NULL DEFAULT 'legacy' AFTER schoolresumes");
        }
    }
}

if(!function_exists('assessment_scheme_for_scope')){
    /* Returns 'cbe', 'legacy', or '' when no school-data row exists. */
    function assessment_scheme_for_scope($con, $batchId, $academicYear, $termId){
        if(!$con || trim((string)$batchId) === '' || trim((string)$termId) === ''){
            return '';
        }
        $batchIdEsc = mysqli_real_escape_string($con, trim((string)$batchId));
        $termIdEsc = mysqli_real_escape_string($con, trim((string)$termId));
        $yearFilter = "";
        if(trim((string)$academicYear) !== ''){
            $yearFilter = " AND academicyear='".mysqli_real_escape_string($con, trim((string)$academicYear))."'";
        }
        $res = @mysqli_query($con, "SELECT assessment_scheme FROM tblschoolinfo
            WHERE batchid='$batchIdEsc' AND termname='$termIdEsc'$yearFilter
            ORDER BY datetimeentry DESC LIMIT 1");
        if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
            $scheme = strtolower(trim((string)$row['assessment_scheme']));
            return in_array($scheme, array('cbe', 'legacy'), true) ? $scheme : '';
        }
        return '';
    }
}

if(!function_exists('assessment_scheme_label')){
    function assessment_scheme_label($scheme){
        $scheme = strtolower(trim((string)$scheme));
        if($scheme === 'cbe'){
            return 'CBE 60/40 (six weighted components)';
        }
        if($scheme === 'legacy'){
            return 'Legacy 30/70 (class score + exam score)';
        }
        return 'Not set (auto-detected from marks)';
    }
}
?>
