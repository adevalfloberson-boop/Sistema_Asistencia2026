# Contexto completo del Sistema de Asistencia Biométrica

> Documento de transferencia para dirección, gestión de proyecto y asistentes de IA.
>
> Actualizado: 3 de diciembre de 2026 (America/Santo_Domingo).

## 1. Resumen ejecutivo

El proyecto es una plataforma web de asistencia escolar construida con Laravel. Su objetivo principal es centralizar estudiantes, cursos, lectores biométricos, marcaciones, entradas, salidas, tardanzas, autorizaciones y reportes.

La instalación escolar actualmente se usa con lectores biométricos ZKTeco compatibles con ADMS. Los lectores se comunican con el servidor por HTTP/HTTPS y reportan eventos utilizando las rutas `/iclock/*`. También existe una API para un agente SDK local que puede consultar lectores por la red interna mediante el puerto habitual `4370`.

El alcance activo es el **portal escolar**: estudiantes, cursos, docentes, lectores, huellas, rostros, asistencia, alertas, correos, reportes y panel público.

La aplicación de producción conocida es:

- Portal: `https://asistencia.asodomae.org`
- Servidor: alojamiento Hestia
- Repositorio: `https://github.com/adevalfloberson-boop/Sistema_Asistencia2026`
- Rama de trabajo al preparar este documento: `codex/fotos-estudiantes`
- Punto de partida de la limpieza: `2c561fb` (`feat: agregar fotos de estudiantes en asistencia`)

## 2. Estado real del código al transferirlo

Esta copia representa el **directorio de trabajo actual**, no solamente el último commit de Git.

Hay cambios locales sin confirmar que incluyen, entre otros:

- Recuperación automática del historial de marcaciones ADMS.
- Consultas de usuarios, huellas, fotografías y logs al lector.
- Comandos ADMS para sincronización de usuarios, enrolamiento y rostros.
- Reglas nuevas para entradas y salidas.
- Mejoras de filtros, dispositivos, panel público y enrolamiento biométrico.
- Una migración nueva para margen de salida escolar.

Por lo tanto:

- GitHub puede estar detrás de la copia local.
- Antes de desplegar se debe revisar el `git diff`, ejecutar pruebas y crear commits organizados.
- No se debe asumir que todos los archivos de esta copia están activos en producción.
- El prototipo empresarial fue retirado de esta copia para mantener el repositorio concentrado en asistencia escolar.

## 3. Tecnologías

### Backend

- PHP `^8.3` (el alojamiento actual ha requerido PHP 8.4 para las dependencias instaladas).
- Laravel `^13.17`.
- Eloquent ORM.
- Sesiones, caché y colas respaldadas por base de datos.
- PostgreSQL en producción; SQLite como configuración local inicial.

### Frontend

- Blade.
- JavaScript sin framework principal.
- Tailwind CSS 4.
- Vite 8.

### Calidad

- Pest 5.
- Laravel Pint.
- Laravel Boost.
- Pruebas principalmente de tipo Feature.

### Integraciones

- Lectores ZKTeco mediante ADMS.
- Agente local SDK mediante API protegida con `X-Biometric-Token`.
- Correo por escuela.
- Panel público por enlace con token.
- Tailscale opcional para un nodo Windows.

## 4. Arquitectura general

```mermaid
flowchart LR
    P[Estudiante o empleado] --> L[Lector biométrico]
    L -->|ADMS HTTP/HTTPS| A[Laravel /iclock]
    S[Agente SDK local] -->|API + token| B[Laravel /api]
    A --> E[adms_events]
    E --> R[AdmsAttendanceProcessor]
    B --> C[BiometricAttendanceRecorder]
    R --> C
    C --> D[(Base de datos)]
    D --> U[Paneles y reportes]
    C --> N[Notificaciones]
```

### Formas de recibir datos

1. **ADMS:** el lector inicia la comunicación y envía eventos al servidor público.
2. **SDK local:** un agente en la red de los lectores consulta dispositivos y envía datos a la API.
3. **Historial solicitado:** el sistema puede enviar un comando al lector para recuperar marcaciones almacenadas.

## 5. Flujo ADMS

### Rutas principales

| Método | Ruta | Propósito |
| --- | --- | --- |
| GET/POST | `/iclock/cdata` | Negociación ADMS, ATTLOG, OPERLOG y otros datos. |
| GET/POST | `/iclock/registry` | Registro y heartbeat del lector. |
| GET | `/iclock/getrequest` | El lector solicita comandos pendientes. |
| POST | `/iclock/devicecmd` | El lector reporta el resultado de un comando. |

### Identificación del lector

- El lector se identifica por su número de serie `SN`.
- Si el número de serie no existe, se descubre y crea como dispositivo pendiente.
- Para procesar asistencia debe estar asignado a una escuela y activo.
- El estado en línea depende de `last_seen_at` y de los límites configurados.

### Procesamiento de una marcación

1. El lector envía `ATTLOG`.
2. `AdmsPayloadParser` interpreta cada línea.
3. `AdmsAttendanceProcessor` conserva el evento en `adms_events`.
4. El sistema busca al estudiante por escuela e `id_lector`.
5. `BiometricAttendanceRecorder` registra o recupera la asistencia.
6. Se deduplican eventos por `device_event_key`.
7. Se reconstruye el orden Entrada/Salida del día.
8. Se envían notificaciones cuando corresponde.

Los eventos que todavía no pueden asociarse quedan como `unmatched` y pueden reintentarse después.

### Recuperación automática

El código local incluye una recuperación periódica por ADMS para pedir al lector su historial. La frecuencia usa `ADMS_RECOVERY_INTERVAL_SECONDS`, con protección contra solicitudes demasiado frecuentes. Esta parte debe verificarse contra cada modelo de lector porque el dialecto de comandos ADMS puede variar.

## 6. Lectores y biometría

### Modos de conexión

- `adms`: conexión iniciada por el lector hacia el servidor.
- `sdk`: agente local conectado al lector en la LAN.
- `hybrid`: combinación de ambos mecanismos.

### Huellas

- Cada estudiante tiene un `id_lector` que debe coincidir con el usuario del dispositivo.
- Los registros de huella se representan en `biometric_enrollments`.
- `finger_index` identifica el dedo.
- Estados comunes: `pending`, `processing`, `enrolled` y `failed`.
- La plantilla de huella es biometría sensible; no debe incluirse en paquetes de contexto ni compartirse por chat.

### Rostros

El modelo `Student` contiene:

- `face_photo_path`
- `face_sync_status`
- `face_consent_at`
- `face_synced_at`

Estados observados: vacío, `pending`, `synced` y `failed`.

Se probaron dos estrategias:

1. Capturar/enrolar la cara directamente en el lector mediante comandos ADMS.
2. Prueba de concepto con un miniserver Windows que recibe una fotografía y realiza comparación facial.

La prueba facial externa demostró que un umbral bajo producía falsos positivos. Se elevó el umbral experimental a `0.8`. Ese miniserver debe considerarse una prueba de concepto, no un componente certificado para decisiones biométricas de alto impacto.

### Limitaciones comprobadas

- Un lector normalmente verifica la huella localmente y puede no enviar una plantilla desconocida al servidor.
- Una fotografía ADMS `FDATA` puede llegar sin PIN cuando el lector no conoce al usuario.
- No se debe asumir que ADMS y el SDK manejan plantillas de huella intercambiables entre todos los modelos o versiones de algoritmo.
- El algoritmo de huella visto en los lectores es ZKFinger VX13; la compatibilidad de plantillas debe verificarse antes de clonar huellas.
- Copiar usuarios y fotografías es distinto de copiar plantillas biométricas.

## 7. Reglas actuales de asistencia escolar

`BiometricAttendanceRecorder` es la autoridad central para registrar marcaciones.

Reglas relevantes:

- La primera marcación válida del día es Entrada.
- La siguiente es Salida y el patrón continúa alternando.
- Las marcaciones se recalculan cronológicamente cuando llega historial atrasado.
- Las entradas se comparan con la hora de entrada y el margen de tardanza de la escuela.
- Una entrada en tiempo real a partir de la hora de salida se ignora.
- Una salida antes de la ventana permitida requiere autorización.
- Actualmente la ventana de salida anticipada se calcula 15 minutos antes de la hora de salida.
- Los eventos históricos no generan las mismas notificaciones que los eventos en vivo.
- Los duplicados por clave de dispositivo no crean una segunda asistencia.
- Los registros ignorados se conservan con una razón para auditoría.

El cierre automático de salidas faltantes está programado diariamente a las `16:30`.

## 8. Módulos del portal escolar

### Superadministración

- Instituciones.
- Administradores.
- Activación/desactivación.
- Respaldo de datos por institución.
- Auditoría básica.

### Administración escolar

- Resumen.
- Dispositivos.
- Registro de huellas y rostro.
- Estudiantes.
- Cursos y áreas.
- Docentes.
- Configuración.
- Actividad en vivo.
- Reportes.

### Docentes

- Sesiones de clase.
- Verificación de asistencia por curso.
- Sincronización de marcaciones automáticas.
- Registro y cierre de listas.

### Panel público

- Enlace por token.
- Resumen de asistencia.
- Actividad reciente.
- Listado de estudiantes según estado.

### Autorización de salida

- Enlace público separado por token.
- Autorizaciones por estudiante y fecha.
- Una salida temprana solo se acepta si existe autorización disponible.

### Correos y alertas

- Notificación de entrada/salida a padres o tutores.
- Reintento de correos pendientes.
- Alertas por desconexión del lector.
- Resumen de estado de dispositivos.

## 9. Cursos, estudiantes e identificadores

- `matricula` identifica al estudiante académicamente.
- `numero_lista` puede cambiar según el curso.
- `id_lector` es el identificador biométrico y no debe cambiar arbitrariamente.
- `course_id` enlaza la estructura académica normalizada.
- `curso`, `area` y `seccion` se conservan también para compatibilidad y reportes.
- Desactivar un curso no elimina a los estudiantes ni sus biometrías.
- Las pantallas principales filtran cursos activos; por eso un estudiante puede existir en la base de datos y no aparecer en ciertos totales si su curso está inactivo.

No se incluye en este paquete una base de datos de producción ni fotografías reales. Los números de estudiantes y estados biométricos cambian durante la operación y deben consultarse en el sistema en vivo.

## 10. API del agente SDK

Las rutas requieren `X-Biometric-Token`, configurado mediante `BIOMETRIC_API_TOKEN`.

| Método | Ruta | Uso |
| --- | --- | --- |
| GET | `/api/biometric/devices` | Lectores activos SDK/híbridos. |
| POST | `/api/biometric/devices/{key}/heartbeat` | Estado, inventario y errores. |
| GET | `/api/biometric/devices/{key}/attendance/checkpoint` | Último punto de sincronización. |
| GET | `/api/biometric/devices/{key}/commands/next` | Próximo comando. |
| POST | `/api/biometric/commands/{command}/complete` | Resultado de comando. |
| POST | `/api/asistencia` | Envío de marcación. |

El puerto SDK típico del lector es `4370`. No debe confundirse con el puerto del servidor web.

## 11. Puerto web y nodo Windows

El proyecto adoptó `2080` como puerto del listener web local/portable.

- Listener Laravel local: `127.0.0.1:2080`.
- Puerto de lector SDK: normalmente `4370`.
- Tailscale Serve puede publicar el listener local.
- El instalador Windows registra una tarea programada y mantiene el servidor y la cola.
- El paquete portable requiere PHP con `pdo_pgsql` y `pgsql` para PostgreSQL.

Archivos principales:

- `scripts/windows/install-school-node.ps1`
- `scripts/windows/run-school-node.ps1`
- `scripts/server.php`
- `documentacion/Migracion_Puerto_2080.md`

## 12. Base de datos principal

### Área escolar

- `schools`
- `users`
- `courses`
- `students`
- `biometric_devices`
- `device_commands`
- `biometric_enrollments`
- `adms_events`
- `attendances`
- `attendance_notifications`
- `school_notification_settings`
- `school_schedule_exceptions`
- `student_attendance_exceptions`
- `class_sessions`
- `class_attendance_verifications`
- `early_departure_authorizations`
- `system_audit_logs`

## 13. Alcance excluido

El prototipo empresarial no forma parte de esta versión ni del despliegue escolar. Si se retoma en el futuro, debe desarrollarse en un repositorio o rama independiente y pasar una revisión propia de seguridad, migraciones y reglas laborales.

## 14. Seguridad y privacidad

Este sistema maneja datos sensibles:

- Identidad de menores.
- Fotografías.
- Plantillas o estados biométricos.
- Correos de tutores.
- Horarios y asistencia.
- Credenciales de dispositivos.

Reglas obligatorias para compartir o desplegar:

- Nunca subir `.env`.
- Nunca compartir contraseñas, tokens, claves SSH o `APP_KEY`.
- Nunca incluir bases de datos de producción.
- Nunca incluir `storage/app` con fotos reales.
- Nunca subir logs porque pueden contener identificadores, payloads o direcciones IP.
- Mantener el repositorio privado si contiene lógica interna.
- Dar acceso GitHub individual a cada colaborador.
- Aplicar mínimo privilegio.
- Obtener consentimiento y definir retención para biometría facial y huellas.
- No usar el miniserver facial experimental como única base para decisiones disciplinarias.

La copia preparada para GPT omite deliberadamente:

- `.env*`
- `.git`
- `vendor`
- `node_modules`
- bases de datos
- logs
- fotos y archivos cargados
- claves privadas
- scripts locales de recuperación de acceso
- artefactos temporales de despliegue
- la aplicación separada `voleyadmin`

## 15. Instalación local de desarrollo

Requisitos:

- PHP compatible con las dependencias instaladas.
- Composer.
- Node.js y npm.
- Extensiones de base de datos correspondientes.

Procedimiento general:

```bash
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan serve --port=2080
php artisan queue:work
php artisan schedule:work
```

En Windows PowerShell se puede usar `Copy-Item .env.example .env` en lugar de `copy` si se prefiere el cmdlet.

## 16. Despliegue

El script `scripts/deploy-hestia.sh` exige:

1. Respaldo confirmado de base de datos.
2. Árbol Git limpio en el servidor.
3. `git pull --ff-only origin main`.
4. Dependencias de producción.
5. Compilación frontend.
6. Modo mantenimiento.
7. Migraciones.
8. Optimización y recarga.
9. Salida del modo mantenimiento.

No desplegar directamente esta copia mientras tenga cambios sin commits y sin pruebas.

## 17. Pruebas

Comandos recomendados:

```bash
php artisan test --compact
vendor/bin/pint --dirty --format agent
npm run build
```

Áreas cubiertas por pruebas Feature:

- ADMS.
- Dispositivos.
- Agente biométrico.
- Sincronización offline.
- Asistencia y cooldown.
- Horarios y salidas.
- Notificaciones.
- Panel público.
- Roles y administración.
- Reportes.

## 18. Archivos que un asistente de IA debe leer primero

1. `AGENTS.md`
2. `documentacion/CONTEXTO_COMPLETO_SISTEMA_ASISTENCIA.md`
3. `documentacion/Flujo_Recoleccion_Biometrica.md`
4. `composer.json`
5. `package.json`
6. `routes/web.php`
7. `app/Http/Controllers/AdmsController.php`
8. `app/Services/AdmsAttendanceProcessor.php`
9. `app/Services/BiometricAttendanceRecorder.php`
10. `app/Http/Controllers/DeviceController.php`
11. `app/Http/Controllers/DashboardController.php`
12. `app/Models/Student.php`
13. `app/Models/BiometricDevice.php`
14. `app/Models/Attendance.php`
15. `database/migrations/`
16. `tests/Feature/`

## 19. Decisiones de diseño que deben conservarse

- `id_lector` es estable; `numero_lista` puede cambiar.
- Los eventos ADMS se conservan antes de procesarlos.
- La deduplicación se basa en una clave de evento estable.
- El historial atrasado debe respetar la hora real del lector.
- Los cursos inactivos no deben desaparecer de la base de datos.
- Las acciones destructivas deben pedir confirmación.
- Las credenciales de dispositivos se almacenan cifradas.
- Los lectores desconocidos se descubren, pero no quedan activos automáticamente.
- Las rutas ADMS están fuera de CSRF por necesidad de protocolo.
- La API SDK requiere token.
- Las notificaciones no deben impedir que una asistencia válida quede guardada.

## 20. Riesgos y pendientes principales

1. **Cambios sin commit:** organizar y revisar antes de compartir por Git como versión oficial.
2. **Diferencia local/producción:** confirmar qué archivos se desplegaron realmente en Hestia.
3. **Compatibilidad ADMS:** probar los comandos por modelo y firmware.
4. **Clonación biométrica:** validar formato y versión antes de mover plantillas.
5. **Rostro:** revisar falsos positivos, calidad, consentimiento y retención.
6. **Backups:** automatizar y probar restauración, no solo descarga.
7. **Monitoreo:** alertas para cola, scheduler, correo y lectores.
8. **README:** el README raíz todavía es el predeterminado de Laravel y debe reemplazarse en una tarea futura.
9. **Secretos históricos:** revisar el historial Git antes de ampliar el acceso al repositorio.

## 21. Cómo mantener el contexto actualizado

El documento es una fotografía del estado actual. Para que un GPT tenga contexto actualizado:

1. Confirmar y subir cambios a GitHub con commits pequeños y descriptivos.
2. Conectar GitHub a la cuenta individual del colaborador.
3. Autorizar únicamente este repositorio.
4. Pedir al GPT que consulte el repositorio antes de responder preguntas técnicas.
5. Mantener este documento dentro del repositorio y actualizarlo cuando cambie arquitectura, despliegue o reglas de negocio.

GitHub es la fuente del código; este documento es la fuente del contexto operativo y de las decisiones.

## 22. Prompt recomendado para el GPT del jefe

```text
Actúa como asistente técnico y de gestión del Sistema de Asistencia Biométrica.
Antes de responder, lee documentacion/CONTEXTO_COMPLETO_SISTEMA_ASISTENCIA.md y AGENTS.md.
Para preguntas sobre implementación, consulta el repositorio conectado y cita los archivos relevantes.
No asumas que los cambios locales están desplegados en producción.
No solicites ni reveles .env, contraseñas, claves SSH, tokens, plantillas biométricas, fotografías reales o bases de datos.
Distingue siempre entre portal escolar, protocolo ADMS y agente SDK.
Cuando propongas cambios, indica impacto, archivos afectados, migraciones, pruebas y plan de reversión.
Responde en español claro para dirección, pero conserva los nombres técnicos exactos cuando sean necesarios.
```

## 23. Glosario

- **ADMS:** modo en que el lector inicia comunicación con un servidor central.
- **ATTLOG:** registro de marcación enviado por el lector.
- **OPERLOG:** datos operativos, usuarios o plantillas enviados por algunos lectores.
- **FDATA:** payload fotográfico observado en algunos modelos.
- **SDK:** biblioteca para comunicarse directamente con el lector en red local.
- **SN:** número de serie del lector.
- **ID lector:** identificador numérico del usuario dentro de los dispositivos.
- **Enrolamiento:** proceso de registrar huella o rostro.
- **Heartbeat:** señal periódica que confirma que un lector o agente está activo.
- **Unmatched:** evento recibido que todavía no puede asociarse a un estudiante.
- **Hestia:** panel/alojamiento usado para el servidor web actual.
- **Tailscale:** red privada utilizada en pruebas para conectar equipos.
