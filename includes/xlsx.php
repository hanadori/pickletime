<?php

function xlsx_col($index) {
    $name = '';
    for ($i = $index + 1; $i > 0; $i = intdiv($i - 1, 26)) {
        $name = chr(65 + ($i - 1) % 26) . $name;
    }
    return $name;
}


function xlsx_text($ref, $text, $style) {
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $text); // remove characters XML cannot hold
    return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
        . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
}


function xlsx_number($ref, $number, $style) {
    return '<c r="' . $ref . '" s="' . $style . '"><v>' . (float) $number . '</v></c>';
}


function xlsx_blank($ref, $style) {
    return '<c r="' . $ref . '" s="' . $style . '"/>';
}


function xlsx_xf($font, $fill, $border, $numFmt, $horizontal, $wrap = false) {
    return '<xf numFmtId="' . $numFmt . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
        . ' applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
        . '<alignment horizontal="' . $horizontal . '" vertical="center"' . ($wrap ? ' wrapText="1"' : '') . '/></xf>';
}


function xlsx_styles() {
    $fonts = [
        '<font><sz val="11"/><name val="Calibri"/></font>',                                              // 0 normal
        '<font><b/><sz val="11"/><name val="Calibri"/></font>',                                          // 1 bold
        '<font><b/><sz val="18"/><color rgb="FF14532D"/><name val="Calibri"/></font>',                   // 2 title
        '<font><b/><sz val="13"/><color rgb="FF1B7F4D"/><name val="Calibri"/></font>',                   // 3 subtitle
        '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>',                   // 4 white bold
        '<font><i/><sz val="10"/><color rgb="FF666666"/><name val="Calibri"/></font>',                   // 5 grey italic
    ];
    $fills = [
        '<fill><patternFill patternType="none"/></fill>',
        '<fill><patternFill patternType="gray125"/></fill>',
        '<fill><patternFill patternType="solid"><fgColor rgb="FF1B7F4D"/><bgColor indexed="64"/></patternFill></fill>', // 2 green
        '<fill><patternFill patternType="solid"><fgColor rgb="FFE8F5EC"/><bgColor indexed="64"/></patternFill></fill>', // 3 light green
    ];
    $side = '<{s} style="thin"><color rgb="FFA9CDB8"/></{s}>';
    $border_all = '<border>' . str_replace('{s}', 'left', $side) . str_replace('{s}', 'right', $side)
        . str_replace('{s}', 'top', $side) . str_replace('{s}', 'bottom', $side) . '<diagonal/></border>';
    $borders = ['<border><left/><right/><top/><bottom/><diagonal/></border>', $border_all];

    
    $xfs = [
        xlsx_xf(0, 0, 0, 0, 'left'),            // 0 default
        xlsx_xf(2, 0, 0, 0, 'center'),          // 1 title
        xlsx_xf(3, 0, 0, 0, 'center'),          // 2 subtitle
        xlsx_xf(1, 0, 0, 0, 'left'),            // 3 info label
        xlsx_xf(0, 0, 0, 0, 'left'),            // 4 info value
        xlsx_xf(4, 2, 1, 0, 'center', true),    // 5 table heading
        xlsx_xf(0, 0, 1, 0, 'left', true),      // 6 text, white row
        xlsx_xf(0, 3, 1, 0, 'left', true),      // 7 text, green row
        xlsx_xf(0, 0, 1, 0, 'center', true),    // 8 centered, white row
        xlsx_xf(0, 3, 1, 0, 'center', true),    // 9 centered, green row
        xlsx_xf(0, 0, 1, 4, 'right'),           // 10 money, white row
        xlsx_xf(0, 3, 1, 4, 'right'),           // 11 money, green row
        xlsx_xf(3, 0, 0, 0, 'left'),            // 12 summary heading
        xlsx_xf(1, 3, 1, 0, 'left'),            // 13 summary label
        xlsx_xf(1, 0, 1, 1, 'right'),           // 14 summary count
        xlsx_xf(1, 0, 1, 4, 'right'),           // 15 summary money
        xlsx_xf(4, 2, 1, 0, 'left'),            // 16 net revenue label
        xlsx_xf(4, 2, 1, 4, 'right'),           // 17 net revenue value
        xlsx_xf(5, 0, 0, 0, 'center'),          // 18 footer
        xlsx_xf(5, 0, 1, 0, 'center'),          // 19 "no results" message
    ];

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="' . count($fonts) . '">' . implode('', $fonts) . '</fonts>'
        . '<fills count="' . count($fills) . '">' . implode('', $fills) . '</fills>'
        . '<borders count="' . count($borders) . '">' . implode('', $borders) . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="' . count($xfs) . '">' . implode('', $xfs) . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}


function xlsx_sheet($report) {
    $last_col = count($report['headers']) - 1;
    $last_letter = xlsx_col($last_col);
    $rows = [];    // finished <row> strings
    $merges = [];
    $r = 0;

    
    $add_row = function ($cells, $height = null) use (&$rows, &$r) {
        $r++;
        $attr = $height ? ' ht="' . $height . '" customHeight="1"' : '';
        $rows[] = '<row r="' . $r . '"' . $attr . '>' . implode('', $cells) . '</row>';
        return $r;
    };

    
    $n = $add_row([xlsx_text('A' . ($r + 1), $report['title'], 1)], 34);
    $merges[] = "A$n:$last_letter$n";
    $n = $add_row([xlsx_text('A' . ($r + 1), $report['subtitle'], 2)], 24);
    $merges[] = "A$n:$last_letter$n";
    $add_row([], 8);

    
    foreach ($report['info'] as $pair) {
        $n = $r + 1;
        $add_row([xlsx_text("A$n", $pair[0], 3), xlsx_text("C$n", $pair[1], 4)], 18);
        $merges[] = "A$n:B$n";
        $merges[] = "C$n:$last_letter$n";
    }
    $add_row([], 8);

    
    $cells = [];
    $n = $r + 1;
    foreach ($report['headers'] as $i => $heading) {
        $cells[] = xlsx_text(xlsx_col($i) . $n, $heading, 5);
    }
    $add_row($cells, 34);

    
    if (empty($report['rows'])) {
        $n = $r + 1;
        $cells = [xlsx_text("A$n", $report['empty_message'], 19)];
        for ($i = 1; $i <= $last_col; $i++) {
            $cells[] = xlsx_blank(xlsx_col($i) . $n, 19);
        }
        $add_row($cells, 24);
        $merges[] = "A$n:$last_letter$n";
    }
    foreach ($report['rows'] as $k => $row) {
        $band = $k % 2; // 0 = white, 1 = light green
        $n = $r + 1;
        $cells = [];
        foreach ($row as $i => $value) {
            $ref = xlsx_col($i) . $n;
            if (in_array($i, $report['money_cols'], true)) {
                $cells[] = xlsx_number($ref, $value, 10 + $band);
            } elseif (in_array($i, $report['center_cols'], true)) {
                $cells[] = xlsx_text($ref, $value, 8 + $band);
            } else {
                $cells[] = xlsx_text($ref, $value, 6 + $band);
            }
        }
        $add_row($cells, 22);
    }

    
    $add_row([], 10);
    $n = $add_row([xlsx_text('A' . ($r + 1), 'SUMMARY', 12)], 22);
    foreach ($report['summary'] as $item) {
        $n = $r + 1;
        $is_net = ($item[2] === 'net');
        $label_style = $is_net ? 16 : 13;
        $value_style = $is_net ? 17 : ($item[2] === 'count' ? 14 : 15);
        $add_row([
            xlsx_text("A$n", $item[0], $label_style),
            xlsx_blank("B$n", $label_style),
            xlsx_blank("C$n", $label_style),
            xlsx_number("D$n", $item[1], $value_style),
        ], 22);
        $merges[] = "A$n:C$n";
    }

    
    $add_row([], 10);
    $n = $add_row([xlsx_text('A' . ($r + 1), '*** End of report ***', 18)], 20);
    $merges[] = "A$n:$last_letter$n";

    $cols = '';
    foreach ($report['widths'] as $i => $width) {
        $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
    }
    $merge_xml = '';
    foreach ($merges as $ref) {
        $merge_xml .= '<mergeCell ref="' . $ref . '"/>';
    }

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:' . $last_letter . $r . '"/>'
        . '<sheetViews><sheetView showGridLines="0" workbookViewId="0"/></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>'
        . '<cols>' . $cols . '</cols>'
        . '<sheetData>' . implode('', $rows) . '</sheetData>'
        . '<mergeCells count="' . count($merges) . '">' . $merge_xml . '</mergeCells>'
        . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
        . '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';
}


function xlsx_zip($files) {
    $dos_time = 0;
    $dos_date = ((2024 - 1980) << 9) | (1 << 5) | 1; // any valid date is fine
    $body = '';
    $central = '';
    $count = 0;
    foreach ($files as $name => $data) {
        $crc = crc32($data);
        $size = strlen($data);
        $offset = strlen($body);
        $body .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dos_time, $dos_date, $crc, $size, $size, strlen($name), 0)
            . $name . $data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $dos_time, $dos_date, $crc, $size, $size,
            strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $count++;
    }
    $end = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($body), 0);
    return $body . $central . $end;
}


function build_xlsx($report) {
    $files = [];
    $files['[Content_Types].xml'] =
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';
    $files['_rels/.rels'] =
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';
    $files['xl/workbook.xml'] =
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Reservations" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $files['xl/_rels/workbook.xml.rels'] =
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';
    $files['xl/styles.xml'] = xlsx_styles();
    $files['xl/worksheets/sheet1.xml'] = xlsx_sheet($report);

    return xlsx_zip($files);
}
?>
