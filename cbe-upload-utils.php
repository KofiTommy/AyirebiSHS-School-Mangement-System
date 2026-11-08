<?php
/* CBE / national-platform score upload helpers.
   Parses the GES CBE export layout:
   School Code | Name | CassRefID | LEARNING_AREA | YearOfEntry | SubCode | SUBJECT | Score | OverallScore
   and matches each row to a local student by stored national ID first,
   then by normalised name matching against the assignment roster. */

if(!function_exists('cbe_ensure_cass_column')){
    function cbe_ensure_cass_column($con){
        if(!semester_registry_column_exists($con, 'tblsystemuser', 'cass_refid')){
            @mysqli_query($con, "ALTER TABLE tblsystemuser ADD COLUMN cass_refid VARCHAR(40) NULL DEFAULT NULL AFTER userid");
            @mysqli_query($con, "ALTER TABLE tblsystemuser ADD INDEX idx_systemuser_cass_refid (cass_refid)");
        }
    }
}

if(!function_exists('cbe_normalize_name')){
    function cbe_normalize_name($name){
        $name = strtoupper(trim((string)$name));
        $name = preg_replace('/[^A-Z0-9 ]/', ' ', $name);
        $name = preg_replace('/\s+/', ' ', $name);
        return trim($name);
    }
}

if(!function_exists('cbe_name_permutations')){
    /* Different sources order Ghanaian names differently
       (first other surname vs surname first other). */
    function cbe_name_permutations($firstname, $othernames, $surname){
        $first = cbe_normalize_name($firstname);
        $other = cbe_normalize_name($othernames);
        $last  = cbe_normalize_name($surname);
        $parts = array();
        foreach(array($first, $other, $last) as $part){
            if($part !== ''){
                $parts[] = $part;
            }
        }
        $perms = array();
        if(count($parts) > 0){
            $perms[] = implode(' ', $parts);
            if(count($parts) > 1){
                $rev = $parts;
                $lastPart = array_pop($rev);
                array_unshift($rev, $lastPart);
                $perms[] = implode(' ', $rev);
            }
        }
        return array_values(array_unique($perms));
    }
}

if(!function_exists('cbe_token_overlap')){
    function cbe_token_overlap($a, $b){
        $ta = array_count_values(explode(' ', cbe_normalize_name($a)));
        $tb = array_count_values(explode(' ', cbe_normalize_name($b)));
        if(count($ta) === 0 || count($tb) === 0){
            return 0;
        }
        $intersect = 0;
        foreach($ta as $token => $count){
            if(isset($tb[$token])){
                $intersect += min($count, $tb[$token]);
            }
        }
        return (int)round(100 * $intersect / max(count($ta), count($tb)));
    }
}

if(!function_exists('cbe_token_containment')){
    /* How completely the shorter name is contained in the longer one.
       Catches extra middle names on one side ("GHARM EMMANUEL KOBBY" vs
       "EMMANUEL GHARM"), so it must be combined with a uniqueness margin. */
    function cbe_token_containment($a, $b){
        $ta = array_count_values(explode(' ', cbe_normalize_name($a)));
        $tb = array_count_values(explode(' ', cbe_normalize_name($b)));
        if(count($ta) === 0 || count($tb) === 0){
            return 0;
        }
        $intersect = 0;
        foreach($ta as $token => $count){
            if(isset($tb[$token])){
                $intersect += min($count, $tb[$token]);
            }
        }
        return (int)round(100 * $intersect / min(count($ta), count($tb)));
    }
}

if(!function_exists('cbe_best_name_match')){
    /* Returns array('userid'=>..., 'score'=>0-100, 'margin'=>points over runner-up).
       The margin lets callers reject ambiguous fuzzy matches instead of
       force-fitting a student. */
    function cbe_best_name_match($excelName, $roster){
        $bestUserId = '';
        $bestScore = 0;
        $secondScore = 0;
        $excelNorm = cbe_normalize_name($excelName);
        if($excelNorm === ''){
            return array('userid' => '', 'score' => 0, 'margin' => 0);
        }
        foreach($roster as $student){
            $candidateBest = 0;
            foreach($student['name_perms'] as $perm){
                similar_text($excelNorm, $perm, $percent);
                if($percent > $candidateBest){
                    $candidateBest = $percent;
                }
            }
            $overlap = cbe_token_overlap($excelNorm, $student['full_name']);
            $containment = cbe_token_containment($excelNorm, $student['full_name']);
            $score = max($candidateBest, $overlap, $containment);
            if($score > $bestScore){
                $secondScore = $bestScore;
                $bestScore = $score;
                $bestUserId = $student['userid'];
            }elseif($score > $secondScore){
                $secondScore = $score;
            }
        }
        return array(
            'userid' => $bestUserId,
            'score' => (int)round($bestScore),
            'margin' => (int)round($bestScore - $secondScore),
        );
    }
}

if(!function_exists('cbe_load_roster')){
    /* Builds the matchable roster for one assignment. */
    function cbe_load_roster($con, $userIds){
        $roster = array();
        $userIds = array_values(array_filter(array_map('strval', $userIds), function($id){ return trim($id) !== ''; }));
        if(count($userIds) === 0){
            return $roster;
        }
        $idParts = array();
        foreach($userIds as $id){
            $idParts[] = "'".mysqli_real_escape_string($con, $id)."'";
        }
        $cassAvailable = semester_registry_column_exists($con, 'tblsystemuser', 'cass_refid');
        $sql = "SELECT su.userid, su.firstname, su.othernames, su.surname".($cassAvailable ? ", su.cass_refid" : ", '' AS cass_refid")."
            FROM tblsystemuser su
            WHERE su.userid IN (".implode(',', $idParts).")
            ORDER BY su.firstname ASC, su.surname ASC";
        $res = mysqli_query($con, $sql);
        if($res){
            while($row = mysqli_fetch_array($res, MYSQLI_ASSOC)){
                $fullName = trim(trim($row['firstname'])." ".trim($row['othernames'])." ".trim($row['surname']));
                $roster[] = array(
                    'userid' => (string)$row['userid'],
                    'full_name' => $fullName,
                    'full_name_norm' => cbe_normalize_name($fullName),
                    'name_perms' => cbe_name_permutations($row['firstname'], $row['othernames'], $row['surname']),
                    'cass_refid' => strtoupper(trim((string)$row['cass_refid'])),
                );
            }
        }
        return $roster;
    }
}

if(!function_exists('cbe_parse_workbook')){
    /* Reads a CBE export workbook and returns parsed rows.
       $errorMessage is filled when the file is unusable. */
    function cbe_parse_workbook($filePath, &$errorMessage){
        $errorMessage = "";
        $xlsx = new SimpleXLSX($filePath);
        if(!$xlsx->success()){
            $errorMessage = "The workbook could not be read as .xlsx (".trim((string)$xlsx->error())."). Save the CBE export in .xlsx format and try again.";
            return array();
        }
        $rows = $xlsx->rows();
        if(!is_array($rows) || count($rows) < 2){
            $errorMessage = "The workbook is empty or has no student rows.";
            return array();
        }

        /* Locate the header row (CBE exports may add title rows above the table). */
        $headerIndex = -1;
        $columnMap = array();
        foreach($rows as $i => $row){
            foreach($row as $cell){
                $cellNorm = preg_replace('/[^a-z0-9]/', '', strtolower((string)$cell));
                if($cellNorm === 'cassrefid'){
                    $headerIndex = $i;
                    break 2;
                }
            }
        }
        if($headerIndex < 0){
            $errorMessage = "Could not find the CBE header row (a 'CassRefID' column is required). Upload the unmodified CBE export.";
            return array();
        }
        foreach($rows[$headerIndex] as $colIndex => $cell){
            $key = preg_replace('/[^a-z0-9]/', '', strtolower((string)$cell));
            if($key !== '' && !isset($columnMap[$key])){
                $columnMap[$key] = $colIndex;
            }
        }
        $needed = array('name' => 'name', 'cassrefid' => 'cassrefid', 'subject' => 'subject', 'score' => 'score', 'overallscore' => 'overallscore');
        foreach($needed as $alias => $key){
            if(!isset($columnMap[$key])){
                $errorMessage = "The CBE export is missing the '".ucfirst($key)."' column. Upload the unmodified CBE export.";
                return array();
            }
            $columnMap[$alias] = $columnMap[$key];
        }

        $parsed = array();
        for($r = $headerIndex + 1; $r < count($rows); $r++){
            $row = $rows[$r];
            $get = function($alias) use ($row, $columnMap){
                $idx = $columnMap[$alias];
                return isset($row[$idx]) ? trim((string)$row[$idx]) : "";
            };
            $name = $get('name');
            $cassId = strtoupper($get('cassrefid'));
            if($name === '' && $cassId === ''){
                continue;
            }
            $parsed[] = array(
                'row_no' => $r + 1,
                'school_code' => $get('schoolcode'),
                'name' => $name,
                'cass_refid' => $cassId,
                'learning_area' => $get('learningarea'),
                'year_of_entry' => $get('yearofentry'),
                'subcode' => $get('subcode'),
                'subject' => $get('subject'),
                'score' => $get('score'),
                'overall' => $get('overallscore'),
            );
        }
        if(count($parsed) === 0){
            $errorMessage = "No student rows were found below the CBE header.";
            return array();
        }
        return $parsed;
    }
}

if(!function_exists('cbe_propose_matches')){
    /* Adds 'status' + 'proposed_userid' to each parsed row.
       Statuses: id | name | fuzzy | unmatched */
    function cbe_propose_matches($parsedRows, $roster, $existingMarkUserIds){
        /* Index roster for fast lookup. */
        $byCass = array();
        $byName = array();
        foreach($roster as $student){
            if($student['cass_refid'] !== ''){
                $byCass[$student['cass_refid']] = $student['userid'];
            }
            foreach($student['name_perms'] as $perm){
                if(!isset($byName[$perm])){
                    $byName[$perm] = array();
                }
                $byName[$perm][] = $student['userid'];
            }
        }

        $out = array();
        foreach($parsedRows as $row){
            $status = 'unmatched';
            $proposed = '';
            $matchScore = 0;

            if($row['cass_refid'] !== '' && isset($byCass[$row['cass_refid']])){
                $status = 'id';
                $proposed = $byCass[$row['cass_refid']];
                $matchScore = 100;
            }else{
                $excelNorm = cbe_normalize_name($row['name']);
                if($excelNorm !== '' && isset($byName[$excelNorm]) && count($byName[$excelNorm]) === 1){
                    $status = 'name';
                    $proposed = $byName[$excelNorm][0];
                    $matchScore = 100;
                }elseif($excelNorm !== '' && isset($byName[$excelNorm]) && count($byName[$excelNorm]) > 1){
                    /* Ambiguous exact name: leave unmatched so the teacher decides. */
                    $status = 'unmatched';
                }else{
                    $best = cbe_best_name_match($row['name'], $roster);
                    /* Fuzzy proposals need a high score AND a clear margin over
                       the runner-up; ambiguous near-ties stay unmatched for the
                       teacher to decide. */
                    if($best['userid'] !== '' && $best['score'] >= 85 && ($best['margin'] >= 8 || $best['score'] >= 95)){
                        $status = 'fuzzy';
                        $proposed = $best['userid'];
                        $matchScore = $best['score'];
                    }
                }
            }

            $row['status'] = $status;
            $row['proposed_userid'] = $proposed;
            $row['match_score'] = $matchScore;
            $row['existing'] = ($proposed !== '' && isset($existingMarkUserIds[$proposed]));
            $out[] = $row;
        }
        return $out;
    }
}

if(!function_exists('cbe_store_cass_mapping')){
    /* Persists a confirmed CassRefID against a student (never overwrites a different ID). */
    function cbe_store_cass_mapping($con, $userId, $cassRefId){
        $userIdSafe = mysqli_real_escape_string($con, (string)$userId);
        $cassSafe = mysqli_real_escape_string($con, strtoupper(trim((string)$cassRefId)));
        if($cassSafe === ''){
            return;
        }
        @mysqli_query($con, "UPDATE tblsystemuser SET cass_refid='$cassSafe'
            WHERE userid='$userIdSafe' AND (cass_refid IS NULL OR cass_refid='')");
    }
}

if(!function_exists('cbe_new_mark_id')){
    function cbe_new_mark_id(){
        try{
            return 'MK'.date('YmdHis').bin2hex(random_bytes(4));
        }catch(Exception $e){
            return 'MK'.date('YmdHis').str_replace('.', '', uniqid('', true));
        }
    }
}
?>
