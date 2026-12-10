<?php
// Builds video_encoder's files/videoEncoderQuality.json from full test results, averaging the results of every test clip
// into one value for each resolution, encoder, speed preset and quality setting.
//
// Usage: php buildQualityTable.php <results folder> <output json file>
// The results folder has a folder per resolution (e.g. 1080, 2160), each with results.json (VMAF scores) and extras.json
// (timeTaken, duration, speed and bitrate), both as [encoder][speed][quality setting][clip].
//
// Each entry in the output is {"vmaf": mean VMAF, "bitrate": mean kbps, "speed": mean encode speed (1 = real time)}.

if($argc !== 3){
    fwrite(STDERR, "Usage: php buildQualityTable.php <results folder> <output json file>\n");
    exit(1);
}

$mean = function(array $values):?float{
    $values = array_filter($values, 'is_numeric');
    return empty($values) ? null : array_sum($values) / count($values);
};

$table = [];
foreach(glob(rtrim($argv[1], '/\\') . '/*', GLOB_ONLYDIR) as $resolutionFolder){
    $resolution = basename($resolutionFolder);
    if(!ctype_digit($resolution)){
        continue;
    }

    $results = json_decode((string) @file_get_contents($resolutionFolder . '/results.json'), true);
    $extras = json_decode((string) @file_get_contents($resolutionFolder . '/extras.json'), true);
    if(!is_array($results)){
        fwrite(STDERR, "No results.json in $resolutionFolder\n");
        exit(1);
    }

    foreach($results as $encoder => $speeds){
        foreach($speeds as $speed => $qualities){
            foreach($qualities as $quality => $vmafs){
                $vmaf = $mean((array) $vmafs);
                if($vmaf === null){
                    continue;
                }

                $entry = ['vmaf' => round($vmaf, 3)];

                $clipExtras = $extras[$encoder][$speed][$quality] ?? null;
                if(is_array($clipExtras)){
                    $bitrate = $mean(array_column($clipExtras, 'bitrate'));
                    $encodeSpeed = $mean(array_column($clipExtras, 'speed'));
                    if($bitrate !== null){
                        $entry['bitrate'] = (int) round($bitrate / 1000);
                    }
                    if($encodeSpeed !== null){
                        $entry['speed'] = round($encodeSpeed, 3);
                    }
                }

                $table[$resolution][$encoder][$speed][(string) $quality] = $entry;
            }
        }
    }
}

if(empty($table)){
    fwrite(STDERR, "No results found in " . $argv[1] . "\n");
    exit(1);
}

ksort($table, SORT_NUMERIC);

// One line per encoder speed preset keeps the file readable without being thousands of lines long.
$json = "{\n";
$resolutions = [];
foreach($table as $resolution => $encoders){
    $encoderLines = [];
    foreach($encoders as $encoder => $speeds){
        $speedLines = [];
        foreach($speeds as $speed => $qualities){
            $speedLines[] = '            ' . json_encode((string) $speed) . ': ' . json_encode($qualities, JSON_PRESERVE_ZERO_FRACTION | JSON_FORCE_OBJECT);
        }
        $encoderLines[] = '        ' . json_encode((string) $encoder) . ": {\n" . implode(",\n", $speedLines) . "\n        }";
    }
    $resolutions[] = '    ' . json_encode((string) $resolution) . ": {\n" . implode(",\n", $encoderLines) . "\n    }";
}
$json .= implode(",\n", $resolutions) . "\n}\n";

if(!is_array(json_decode($json, true)) || file_put_contents($argv[2], $json) === false){
    fwrite(STDERR, "Failed to write " . $argv[2] . "\n");
    exit(1);
}

echo "Wrote " . $argv[2] . " (" . round(strlen($json) / 1024) . " KB)\n";
