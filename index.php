<?php
use PhpOffice\PhpSpreadsheet\IOFactory;

require __DIR__ . '/vendor/autoload.php';

function download(
    string $fileNum = '202406',
    array $states = ['North Carolina','South Carolina','Florida','Indiana','Ohio','Kentucky']
): string {
    // Determine URL based on year logic
    $year = intval(substr($fileNum, 0, 4));
    $prefix = ($year <= 2023) ? 'msamonthly' : 'cbsamonthly';
    $xlsUrl = "https://www.census.gov/construction/bps/xls/{$prefix}_{$fileNum}.xls";

    $outPath = __DIR__ . "/data/{$fileNum}.csv";

    $stateToAbbr = [
        'Alabama'=>'AL','Alaska'=>'AK','Arizona'=>'AZ','Arkansas'=>'AR','California'=>'CA','Colorado'=>'CO','Connecticut'=>'CT',
        'Delaware'=>'DE','District of Columbia'=>'DC','Florida'=>'FL','Georgia'=>'GA','Hawaii'=>'HI','Idaho'=>'ID','Illinois'=>'IL',
        'Indiana'=>'IN','Iowa'=>'IA','Kansas'=>'KS','Kentucky'=>'KY','Louisiana'=>'LA','Maine'=>'ME','Maryland'=>'MD','Massachusetts'=>'MA',
        'Michigan'=>'MI','Minnesota'=>'MN','Mississippi'=>'MS','Missouri'=>'MO','Montana'=>'MT','Nebraska'=>'NE','Nevada'=>'NV',
        'New Hampshire'=>'NH','New Jersey'=>'NJ','New Mexico'=>'NM','New York'=>'NY','North Carolina'=>'NC','North Dakota'=>'ND',
        'Ohio'=>'OH','Oklahoma'=>'OK','Oregon'=>'OR','Pennsylvania'=>'PA','Rhode Island'=>'RI','South Carolina'=>'SC','South Dakota'=>'SD',
        'Tennessee'=>'TN','Texas'=>'TX','Utah'=>'UT','Vermont'=>'VT','Virginia'=>'VA','Washington'=>'WA','West Virginia'=>'WV',
        'Wisconsin'=>'WI','Wyoming'=>'WY'
    ];
    $wantedAbbr = array_values(array_intersect_key($stateToAbbr, array_flip($states)));
    $abbrRegex  = '/,\s*(' . implode('|', array_map('preg_quote', $wantedAbbr)) . ')\s*$/i';

    // Download
    $tmpXls = sys_get_temp_dir() . "/{$fileNum}_" . uniqid('', true) . '.xls';
    $data = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($xlsUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => '',
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT        => 120,
        ]);
        $data = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($data === false || $code >= 400) $data = null;
    }
    if ($data === null) $data = @file_get_contents($xlsUrl);
    if ($data === false || $data === null) throw new RuntimeException("Failed to download XLS from: $xlsUrl");
    file_put_contents($tmpXls, $data);

    $reader = IOFactory::createReader('Xls');
    $spreadsheet = $reader->load($tmpXls);
    $sheet = $spreadsheet->getActiveSheet();
    $rows = $sheet->toArray(null, true, true, true);

    $fp = fopen($outPath, 'w');
    if (!$fp) throw new RuntimeException("Cannot write $outPath");

    $nameColIndex = null;
    foreach ($rows as $row) {
        $values = array_values($row);

        if ($nameColIndex === null) {
            foreach ($values as $i => $v) {
                if (is_string($v) && trim($v) === 'Name') {
                    $nameColIndex = $i;
                    fputcsv($fp, $values, ',', '"', '\\');
                    break;
                }
            }
            continue;
        }

        $nameCell = $values[$nameColIndex] ?? '';
        if (is_string($nameCell) && preg_match($abbrRegex, trim($nameCell))) {
            fputcsv($fp, $values, ',', '"', '\\');
        }
    }

    fclose($fp);
    @unlink($tmpXls);

    return realpath('./data/'.$outPath);
}


download(202506);
?>