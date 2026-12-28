<?php
require_once __DIR__.'/fpdf181/fpdf.php';
require_once __DIR__.'/terminal-report-pdf-utils.php';

function tp_pdf($school, $name, $columns, $waec=false){
    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetAutoPageBreak(false);
    $pdf->SetMargins(10,10);
    $pdf->SetDrawColor(182,201,209);
    $pdf->SetTextColor(23,52,67);
    $logo = basename($school['logo']);
    $pages = array_chunk($columns, 5);
    foreach ($pages as $index => $page) {
        $pdf->AddPage();
        foreach (array_unique([$logo, 'logo.png', 'logo.jpeg']) as $file) {
            foreach (['logo','images/logo'] as $dir) {
                $path = __DIR__.'/'.$dir.'/'.$file;
                if (!is_file($path) || !preg_match('/\.(png|jpe?g)$/iD',$file)) continue;
                try {
                    $pdf->Image($path,10,10,18,18);
                    break 2;
                } catch (Exception $e) { continue; }
            }
        }
        $line = function($value,$size,$style='',$height=6) use ($pdf){
            $pdf->SetFont('Arial',$style,$size);
            $pdf->SetX(30);
            $pdf->MultiCell(150,$height,tr_terminal_report_pdf_text($value),0,'C');
        };
        $line($school['company_name'],14,'B');
        $line(implode('  |  ',array_filter([$school['address'],$school['location'],$school['telephone1'],$school['telephone2']])),9);
        $pdf->Ln(5);
        $line($waec?'WAEC SUBJECT PERFORMANCE BY EXAMINATION YEAR':'PERFORMANCE ANALYSIS BY CLASS AND TEACHER',11,'B');
        $line($name,12,'B');
        $pdf->Ln(4);
        $w = 158/count($page);
        $pdf->SetFont('Arial','B',9);
        $pdf->SetFillColor(218,240,236);
        $pdf->Cell(32,8,'Period',1,0,'C',true);
        foreach (array_count_values(array_column($page,'period')) as $period=>$count) {
            $pdf->SetFont('Arial','B',8);
            $pdf->Cell($count*$w,8,$period,1,0,'C',true);
        }
        $pdf->Ln();
        foreach (['subject'=>'Course','class_name'=>'Class','batch'=>'Batch'] as $field=>$label) {
            $y = $pdf->GetY();
            $pdf->SetFont('Arial','B',8);
            $bottom = $y+6;
            foreach ($page as $i=>$col) {
                $pdf->SetXY(42+$i*$w,$y+1);
                $pdf->MultiCell($w,4,tr_terminal_report_pdf_text($col[$field] ?? '-'),0,'C');
                $bottom = max($bottom,$pdf->GetY()+1);
            }
            $pdf->SetXY(10,$y);
            $pdf->Cell(32,$bottom-$y,$label,1,0,'C');
            foreach ($page as $col) $pdf->Cell($w,$bottom-$y,'',1);
            $pdf->Ln();
        }
        foreach (array_keys($page[0]['values']) as $i=>$label) {
            if ($label === 'A1-C6 %') {
                $pdf->SetFillColor(218,240,236);
                $pdf->Cell(190,7,'PERCENTAGE OF GRADED RESULTS',1,1,'C',true);
            }
            $pdf->SetFont('Arial',$i>=9?'B':'',9);
            $pdf->SetFillColor(239,245,248);
            $h = $waec ? 6 : 7;
            $pdf->Cell(32,$h,$label,1,0,'C',true);
            foreach ($page as $col) $pdf->Cell($w,$h,(string)$col['values'][$label],1,0,'C',$i===9);
            $pdf->Ln();
        }
        $pdf->SetFont('Arial','',8);
        $pdf->Ln(3);
        $pdf->MultiCell(190,5,$waec
            ? 'All classes includes the full subject in the selected examination file. Rates use graded results only. Change (pp) compares credit rates with the previous year for the same teacher, subject and group.'
            : 'Internal semester marks only. Incomplete or conflicting entries are excluded from graded totals. Students without any marks are not counted.');
        $pdf->SetY(267);
        $pdf->Cell(65,6,'Assistant Head (Academics)', 'T',0,'C');
        $pdf->Cell(125,6,date('d M Y').'     /     Page '.($index+1).' of '.count($pages),0,0,'R');
    }
    return $pdf;
}
