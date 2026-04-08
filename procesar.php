<?php
/**
 * SUFA MUEBLES — Backend de Landing
 * Recibe formulario de 6 pasos, califica, envía a Meta CAPI + Kommo CRM
 */

// CONFIGURACIÓN
$META_PIXEL_ID      = 'TU_PIXEL_ID_ACA';
$META_ACCESS_TOKEN  = 'TU_ACCESS_TOKEN_ACA';
$KOMMO_SUBDOMAIN    = 'TU_SUBDOMINIO';
$KOMMO_ACCESS_TOKEN = 'TU_TOKEN_KOMMO_ACA';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['error' => 'Método no permitido']); exit; }

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || empty($input['nombre']) || empty($input['whatsapp'])) { http_response_code(400); echo json_encode(['error' => 'Datos incompletos']); exit; }

$nombre      = trim($input['nombre']);
$whatsapp    = trim($input['whatsapp']);
$diseno      = trim($input['diseno'] ?? '');
$medida      = trim($input['medida'] ?? '');
$tela        = trim($input['tela'] ?? '');
$presupuesto = trim($input['presupuesto'] ?? '');

// 1. CALIFICAR
$calificado = ($presupuesto === 'Sí' || $presupuesto === 'Sí, mi presupuesto es mayor');
$etiqueta = $calificado ? 'Calificado' : 'No calificado';

// 2. META CAPI
if ($META_PIXEL_ID !== 'TU_PIXEL_ID_ACA') {
    $ch = curl_init("https://graph.facebook.com/v19.0/{$META_PIXEL_ID}/events");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'data' => [[
                'event_name' => $calificado ? 'QualifiedLead' : 'Lead',
                'event_time' => time(),
                'action_source' => 'website',
                'event_source_url' => $_SERVER['HTTP_REFERER'] ?? 'https://sufa.com.ar/asesorate/',
                'user_data' => [
                    'ph' => hash('sha256', preg_replace('/[^0-9]/', '', $whatsapp)),
                    'fn' => hash('sha256', mb_strtolower($nombre)),
                    'country' => hash('sha256', 'ar'),
                ],
                'custom_data' => [
                    'lead_type' => $etiqueta, 'diseno' => $diseno,
                    'medida' => $medida, 'tela' => $tela, 'presupuesto' => $presupuesto,
                ],
            ]],
            'access_token' => $META_ACCESS_TOKEN,
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
    ]);
    curl_exec($ch); curl_close($ch);
}

// 3. KOMMO CRM
if ($KOMMO_SUBDOMAIN !== 'TU_SUBDOMINIO') {
    $base = "https://{$KOMMO_SUBDOMAIN}.kommo.com/api/v4";
    $h = ['Content-Type: application/json', "Authorization: Bearer {$KOMMO_ACCESS_TOKEN}"];

    $ch = curl_init("{$base}/contacts");
    curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode([[
        'name'=>$nombre, 'custom_fields_values'=>[['field_code'=>'PHONE','values'=>[['value'=>$whatsapp,'enum_code'=>'WORK']]]]
    ]]), CURLOPT_HTTPHEADER=>$h, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10]);
    $cr = json_decode(curl_exec($ch),true); curl_close($ch);
    $cid = $cr['_embedded']['contacts'][0]['id'] ?? null;

    $ch = curl_init("{$base}/leads");
    curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode([[
        'name'=>"Landing - {$nombre} - {$diseno}",
        'tags'=>[['name'=>$etiqueta],['name'=>'Landing']],
        '_embedded'=>['contacts'=>$cid?[['id'=>$cid]]:[]]
    ]]), CURLOPT_HTTPHEADER=>$h, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10]);
    $lr = json_decode(curl_exec($ch),true); curl_close($ch);
    $lid = $lr['_embedded']['leads'][0]['id'] ?? null;

    if ($lid) {
        $nota = "Diseño: {$diseno}\nMedida: {$medida}\nTela: {$tela}\nPresupuesto: {$presupuesto}\nCalificación: {$etiqueta}";
        $ch = curl_init("{$base}/leads/{$lid}/notes");
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode([['note_type'=>'common','params'=>['text'=>$nota]]]),
            CURLOPT_HTTPHEADER=>$h, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10]);
        curl_exec($ch); curl_close($ch);
    }
}

// 4. RESPUESTA
echo json_encode(['calificado' => $calificado]);
