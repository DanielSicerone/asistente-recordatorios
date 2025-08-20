<?php
/**
 * Asistente Virtual para WordPress
 * Archivo: asistente.php (colocar en la raíz de WordPress)
 */

// Configurar zona horaria (cambia por la tuya)
date_default_timezone_set('America/Argentina/Buenos_Aires'); // Argentina

// Configuración
$groq_api_key = 
$recordatorios_file = 'recordatorios.json';

// Función para llamar a la API de Groq
function llamarGroqAPI($mensaje, $api_key) {
    $url = 'https://api.groq.com/openai/v1/chat/completions';
    
    $data = [
        'model' => 'llama3-8b-8192',
        'messages' => [
            [
                'role' => 'system',
                'content' => 'Eres un asistente virtual útil y amigable llamado Alex. Respondes en español y puedes ayudar con información general y recordatorios.'
            ],
            [
                'role' => 'user',
                'content' => $mensaje
            ]
        ],
        'temperature' => 0.7,
        'max_tokens' => 1024
    ];
    
    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $api_key
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code == 200) {
        $result = json_decode($response, true);
        return $result['choices'][0]['message']['content'] ?? 'Error en la respuesta';
    } else {
        return 'Error: No se pudo conectar con el asistente';
    }
}

// Función para cargar recordatorios
function cargarRecordatorios($archivo) {
    if (file_exists($archivo)) {
        $contenido = file_get_contents($archivo);
        return json_decode($contenido, true) ?: [];
    }
    return [];
}

// Función para guardar recordatorios
function guardarRecordatorios($recordatorios, $archivo) {
    file_put_contents($archivo, json_encode($recordatorios, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

// Función para parsear tiempo
function parsearTiempo($texto_tiempo) {
    $texto_tiempo = strtolower(trim($texto_tiempo));
    $ahora = new DateTime('now', new DateTimeZone('America/Argentina/Buenos_Aires'));
    
    try {
        if (preg_match('/(\d+)\s*minuto/', $texto_tiempo, $matches)) {
            $ahora->add(new DateInterval('PT' . $matches[1] . 'M'));
        } elseif (preg_match('/(\d+)\s*hora/', $texto_tiempo, $matches)) {
            $ahora->add(new DateInterval('PT' . $matches[1] . 'H'));
        } elseif (preg_match('/(\d+)\s*d[ií]a/', $texto_tiempo, $matches)) {
            $ahora->add(new DateInterval('P' . $matches[1] . 'D'));
        } elseif (preg_match('/(\d+)\s*semana/', $texto_tiempo, $matches)) {
            $ahora->add(new DateInterval('P' . ($matches[1] * 7) . 'D'));
        } else {
            $ahora->add(new DateInterval('PT5M')); // 5 minutos por defecto
        }
    } catch (Exception $e) {
        $ahora->add(new DateInterval('PT5M')); // 5 minutos por defecto en caso de error
    }
    
    return $ahora;
}

// Procesar comandos de recordatorio
function procesarRecordatorio($mensaje, $recordatorios_file) {
    $mensaje_lower = strtolower($mensaje);
    
    // Comando: recordar algo en X tiempo
    if (strpos($mensaje_lower, 'recordar ') === 0 && strpos($mensaje_lower, ' en ') !== false) {
        $sin_recordar = substr($mensaje, 9); // Quitar "recordar "
        $partes = explode(' en ', $sin_recordar, 2);
        
        if (count($partes) == 2) {
            $mensaje_recordatorio = trim($partes[0]);
            $tiempo_str = trim($partes[1]);
            
            $fecha_hora = parsearTiempo($tiempo_str);
            $recordatorios = cargarRecordatorios($recordatorios_file);
            
            $nuevo_recordatorio = [
                'id' => count($recordatorios) + 1,
                'mensaje' => $mensaje_recordatorio,
                'fecha_hora' => $fecha_hora->format('Y-m-d H:i:s'),
                'activo' => true,
                'creado' => (new DateTime('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m-d H:i:s')
            ];
            
            $recordatorios[] = $nuevo_recordatorio;
            guardarRecordatorios($recordatorios, $recordatorios_file);
            
            return "✅ Recordatorio creado (ID: {$nuevo_recordatorio['id']}): '{$mensaje_recordatorio}' para {$fecha_hora->format('d/m/Y H:i')}";
        }
    }
    
    // Comando: mis recordatorios
    elseif (strpos($mensaje_lower, 'mis recordatorios') !== false || strpos($mensaje_lower, 'ver recordatorios') !== false) {
        $recordatorios = cargarRecordatorios($recordatorios_file);
        $activos = array_filter($recordatorios, function($r) { return $r['activo']; });
        
        if (empty($activos)) {
            return "📋 No tienes recordatorios activos.";
        }
        
        $resultado = "📋 Tus recordatorios activos:\n";
        foreach ($activos as $r) {
            $fecha = DateTime::createFromFormat('Y-m-d H:i:s', $r['fecha_hora'], new DateTimeZone('America/Argentina/Buenos_Aires'));
            $resultado .= "ID {$r['id']}: {$r['mensaje']} - {$fecha->format('d/m/Y H:i')}\n";
        }
        return $resultado;
    }
    
    // Comando: borrar recordatorio
    elseif (strpos($mensaje_lower, 'borrar recordatorio ') === 0) {
        $id_str = trim(substr($mensaje, 20));
        $id = intval($id_str);
        
        if ($id > 0) {
            $recordatorios = cargarRecordatorios($recordatorios_file);
            
            foreach ($recordatorios as &$recordatorio) {
                if ($recordatorio['id'] == $id && $recordatorio['activo']) {
                    $recordatorio['activo'] = false;
                    guardarRecordatorios($recordatorios, $recordatorios_file);
                    return "✅ Recordatorio {$id} eliminado.";
                }
            }
            return "❌ No se encontró el recordatorio {$id}.";
        }
        return "❌ ID de recordatorio inválido.";
    }
    
    return null; // No es un comando de recordatorio
}

// Manejar peticiones AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'chat':
            $mensaje = $_POST['mensaje'] ?? '';
            
            if (empty($mensaje)) {
                echo json_encode(['error' => 'Mensaje vacío']);
                exit;
            }
            
            // Verificar si es comando de recordatorio
            $resultado_recordatorio = procesarRecordatorio($mensaje, $recordatorios_file);
            
            if ($resultado_recordatorio) {
                $respuesta = $resultado_recordatorio;
            } else {
                // Llamar a Groq API
                $respuesta = llamarGroqAPI($mensaje, $groq_api_key);
            }
            
            echo json_encode(['respuesta' => $respuesta, 'exito' => true]);
            exit;
            
        case 'recordatorios':
            $recordatorios = cargarRecordatorios($recordatorios_file);
            $activos = array_filter($recordatorios, function($r) { return $r['activo']; });
            echo json_encode(['recordatorios' => array_values($activos), 'exito' => true]);
            exit;
            
        case 'verificar_recordatorios':
            $recordatorios = cargarRecordatorios($recordatorios_file);
            $ahora = new DateTime('now', new DateTimeZone('America/Argentina/Buenos_Aires'));
            $recordatorios_vencidos = [];
            
            foreach ($recordatorios as &$recordatorio) {
                if ($recordatorio['activo']) {
                    $fecha_recordatorio = DateTime::createFromFormat('Y-m-d H:i:s', $recordatorio['fecha_hora'], new DateTimeZone('America/Argentina/Buenos_Aires'));
                    
                    if ($fecha_recordatorio <= $ahora) {
                        $recordatorio['activo'] = false;
                        $recordatorio['notificado'] = true;
                        $recordatorios_vencidos[] = $recordatorio;
                    }
                }
            }
            
            if (!empty($recordatorios_vencidos)) {
                guardarRecordatorios($recordatorios, $recordatorios_file);
            }
            
            echo json_encode([
                'recordatorios_vencidos' => $recordatorios_vencidos,
                'exito' => true
            ]);
            exit;
            
        case 'limpiar':
            // En PHP, simplemente confirmamos la limpieza (el historial está en el cliente)
            echo json_encode(['exito' => true, 'mensaje' => 'Historial limpiado']);
            exit;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alex - Asistente Virtual</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .chat-container {
            width: 90%;
            max-width: 800px;
            height: 90vh;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .chat-header {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            color: white;
            padding: 20px;
            text-align: center;
            position: relative;
        }

        .chat-header h1 {
            font-size: 24px;
            margin-bottom: 5px;
        }

        .chat-header p {
            opacity: 0.9;
            font-size: 14px;
        }

        .status-indicator {
            position: absolute;
            top: 20px;
            right: 20px;
            width: 12px;
            height: 12px;
            background: #10b981;
            border-radius: 50%;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }

        .chat-messages {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .message {
            max-width: 80%;
            padding: 12px 16px;
            border-radius: 18px;
            font-size: 14px;
            line-height: 1.4;
            animation: fadeIn 0.3s ease-in;
            white-space: pre-wrap;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .message.user {
            align-self: flex-end;
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            color: white;
            border-bottom-right-radius: 4px;
        }

        .message.assistant {
            align-self: flex-start;
            background: #f3f4f6;
            color: #374151;
            border-bottom-left-radius: 4px;
        }

        .message.system {
            align-self: center;
            background: #fef3c7;
            color: #92400e;
            font-style: italic;
            max-width: 90%;
            text-align: center;
        }

        .chat-input-container {
            padding: 20px;
            background: #f9fafb;
            border-top: 1px solid #e5e7eb;
        }

        .chat-input-wrapper {
            display: flex;
            gap: 10px;
            align-items: flex-end;
        }

        .chat-input {
            flex: 1;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 25px;
            font-size: 14px;
            resize: none;
            min-height: 44px;
            max-height: 120px;
            font-family: inherit;
            transition: border-color 0.2s;
        }

        .chat-input:focus {
            outline: none;
            border-color: #4f46e5;
        }

        .send-button, .clear-button {
            padding: 12px 20px;
            border: none;
            border-radius: 25px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .send-button {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            color: white;
            min-width: 80px;
        }

        .send-button:hover:not(:disabled) {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.3);
        }

        .send-button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .clear-button {
            background: #ef4444;
            color: white;
            min-width: 70px;
        }

        .clear-button:hover {
            background: #dc2626;
            transform: translateY(-1px);
        }

        .commands-info {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 12px;
            padding: 15px;
            margin: 10px 0;
            font-size: 13px;
            color: #1d4ed8;
        }

        .commands-info h4 {
            margin-bottom: 8px;
            color: #1e40af;
        }

        .commands-info ul {
            list-style: none;
            margin-left: 10px;
        }

        .commands-info li {
            margin-bottom: 4px;
        }

        .commands-info code {
            background: #dbeafe;
            padding: 2px 6px;
            border-radius: 4px;
            font-family: 'Courier New', monospace;
        }

        @media (max-width: 768px) {
            .chat-container {
                width: 100%;
                height: 100vh;
                border-radius: 0;
            }

            .message {
                max-width: 85%;
                font-size: 13px;
            }

            .chat-input-wrapper {
                flex-direction: column;
                gap: 10px;
            }

            .send-button, .clear-button {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="chat-container">
        <div class="chat-header">
            <h1>🤖 Alex - Asistente Virtual</h1>
            <p>Tu asistente inteligente con recordatorios y notificaciones</p>
            <div class="status-indicator"></div>
        </div>

        <div class="chat-messages" id="chatMessages">
            <div class="message system">
                ¡Hola! Soy Alex, tu asistente virtual. Puedo ayudarte con información general y gestionar tus recordatorios con notificaciones automáticas.
            </div>
            
            <div class="commands-info">
                <h4>📋 Comandos de recordatorios:</h4>
                <ul>
                    <li>• <code>recordar [mensaje] en [tiempo]</code> - Crear recordatorio</li>
                    <li>• <code>mis recordatorios</code> - Ver recordatorios activos</li>
                    <li>• <code>borrar recordatorio [id]</code> - Eliminar recordatorio</li>
                </ul>
                <p><strong>Ejemplos:</strong> "recordar llamar a mamá en 2 horas", "recordar reunión en 30 minutos"</p>
            </div>
        </div>

        <div class="chat-input-container">
            <div class="chat-input-wrapper">
                <textarea 
                    id="chatInput" 
                    class="chat-input" 
                    placeholder="Escribe tu mensaje o comando aquí..."
                    rows="1"
                ></textarea>
                <button id="sendButton" class="send-button">Enviar</button>
                <button id="clearButton" class="clear-button">Limpiar</button>
            </div>
        </div>
    </div>

    <script>
        class ChatApp {
            constructor() {
                this.chatMessages = document.getElementById('chatMessages');
                this.chatInput = document.getElementById('chatInput');
                this.sendButton = document.getElementById('sendButton');
                this.clearButton = document.getElementById('clearButton');
                
                this.initEventListeners();
                this.startNotificationSystem();
            }

            initEventListeners() {
                this.sendButton.addEventListener('click', () => this.sendMessage());
                this.clearButton.addEventListener('click', () => this.clearChat());
                
                this.chatInput.addEventListener('keypress', (e) => {
                    if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        this.sendMessage();
                    }
                });
            }

            startNotificationSystem() {
                // Verificar recordatorios periódicamente
                setInterval(async () => {
                    try {
                        const formData = new FormData();
                        formData.append('action', 'verificar_recordatorios');

                        const response = await fetch(window.location.href, {
                            method: 'POST',
                            body: formData
                        });

                        const data = await response.json();
                        
                        if (data.recordatorios_vencidos && data.recordatorios_vencidos.length > 0) {
                            // Mostrar notificación del navegador
                            data.recordatorios_vencidos.forEach(recordatorio => {
                                this.mostrarNotificacion(recordatorio.mensaje);
                                this.addMessage(`🔔 ¡RECORDATORIO!: ${recordatorio.mensaje}`, 'system');
                            });
                        }
                    } catch (error) {
                        console.log('Error verificando recordatorios:', error);
                    }
                }, 60000); // Verificar cada 60 segundos

                // Solicitar permisos de notificación
                this.solicitarPermisosNotificacion();
            }

            solicitarPermisosNotificacion() {
                if ('Notification' in window && Notification.permission === 'default') {
                    Notification.requestPermission().then(permission => {
                        if (permission === 'granted') {
                            this.addMessage('✅ Notificaciones habilitadas. Te avisaré cuando llegue la hora de tus recordatorios.', 'system');
                        } else {
                            this.addMessage('⚠️ Notificaciones deshabilitadas. Puedes usar "mis recordatorios" para verificar manualmente.', 'system');
                        }
                    });
                }
            }

            mostrarNotificacion(mensaje) {
                if ('Notification' in window && Notification.permission === 'granted') {
                    const notification = new Notification('🔔 Recordatorio - Alex', {
                        body: mensaje,
                        icon: 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><text y=".9em" font-size="90">🤖</text></svg>',
                        badge: 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><text y=".9em" font-size="90">🔔</text></svg>',
                        requireInteraction: true,
                        tag: 'recordatorio'
                    });

                    // Auto-cerrar después de 10 segundos
                    setTimeout(() => notification.close(), 10000);
                    
                    // Reproducir sonido (opcional)
                    try {
                        const audio = new Audio('data:audio/wav;base64,UklGRjAAAABXQVZFZm10IBAAAAABAAEARKwAAIhYAQACABAAZGF0YQwAAAAgACAgICAgIAAgACAgIA==');
                        audio.play().catch(() => {}); // Si falla, no hacer nada
                    } catch (e) {
                        // Navegador no soporta audio
                    }
                }
            }

            addMessage(content, type = 'user') {
                const messageDiv = document.createElement('div');
                messageDiv.className = `message ${type}`;
                messageDiv.textContent = content;
                
                this.chatMessages.appendChild(messageDiv);
                this.scrollToBottom();
            }

            scrollToBottom() {
                this.chatMessages.scrollTop = this.chatMessages.scrollHeight;
            }

            async sendMessage() {
                const message = this.chatInput.value.trim();
                
                if (!message) return;

                this.sendButton.disabled = true;
                this.chatInput.value = '';

                this.addMessage(message, 'user');

                try {
                    const formData = new FormData();
                    formData.append('action', 'chat');
                    formData.append('mensaje', message);

                    const response = await fetch(window.location.href, {
                        method: 'POST',
                        body: formData
                    });

                    const data = await response.json();
                    
                    if (data.exito) {
                        this.addMessage(data.respuesta, 'assistant');
                    } else {
                        this.addMessage('Error: ' + (data.error || 'Error desconocido'), 'system');
                    }

                } catch (error) {
                    this.addMessage('Error de conexión: ' + error.message, 'system');
                } finally {
                    this.sendButton.disabled = false;
                    this.chatInput.focus();
                }
            }

            async clearChat() {
                if (confirm('¿Estás seguro de que quieres limpiar el chat?')) {
                    // Limpiar mensajes excepto el inicial y la info
                    const messages = this.chatMessages.children;
                    for (let i = messages.length - 1; i >= 2; i--) {
                        messages[i].remove();
                    }
                    this.addMessage('Chat limpiado correctamente.', 'system');
                }
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            new ChatApp();
        });
    </script>
</body>
</html>