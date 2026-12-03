# Guía para compartir el proyecto con el GPT del jefe

## Resultado recomendado

Usar tres componentes diferentes:

1. **Proyecto compartido de ChatGPT:** conversaciones, contexto y documentos.
2. **GitHub privado:** código fuente actualizado y control de versiones.
3. **Paquete ZIP saneado:** fotografía inicial del proyecto para transferencia o respaldo de contexto.

No compartir una sola contraseña de ChatGPT. Cada persona debe usar su propia cuenta.

## Opción A: proyecto compartido en ChatGPT

1. Crear un proyecto en ChatGPT.
2. Pulsar **Compartir**.
3. Invitar el correo de la cuenta del jefe.
4. Dar acceso de Chat o Edición.
5. Subir primero `CONTEXTO_COMPLETO_SISTEMA_ASISTENCIA.md`.
6. Subir documentos adicionales necesarios.
7. Agregar el prompt recomendado incluido al final del documento de contexto.

La cuenta Pro permite proyectos compartidos. Cada colaborador debe entrar con su propia cuenta.

## Opción B: conectar el GitHub del jefe

### Preparación en GitHub

1. Verificar que el repositorio sea privado si contiene lógica interna.
2. Invitar al usuario GitHub del jefe como colaborador con permiso de lectura.
3. No darle acceso administrativo si solamente necesita consultar.
4. Revisar que `.env`, bases de datos, logs, fotos y claves nunca hayan sido confirmados en Git.
5. Subir los cambios locales mediante commits revisados. La conexión de ChatGPT solo puede leer lo que realmente está en GitHub.

### Conexión en ChatGPT

En la cuenta individual del jefe:

1. Abrir **Configuración**.
2. Entrar a **Plugins** o **Apps**, según el nombre disponible en su interfaz.
3. Buscar GitHub y elegir **Conectar**.
4. Autorizar la aplicación de ChatGPT en GitHub.
5. Seleccionar únicamente `Sistema_Asistencia2026`.
6. Abrir un chat compatible con GitHub y pedir que consulte el repositorio.

Ejemplo:

```text
Consulta el repositorio Sistema_Asistencia2026. Lee primero AGENTS.md y
documentacion/CONTEXTO_COMPLETO_SISTEMA_ASISTENCIA.md. Explícame el estado
actual del sistema, los riesgos y los cambios todavía no desplegados.
```

## Qué puede hacer la conexión GitHub

- Leer archivos autorizados.
- Buscar clases, funciones y rutas.
- Comparar commits y ramas cuando la experiencia lo permita.
- Explicar código con referencias al repositorio.

La conexión normal de GitHub en ChatGPT es principalmente de lectura. Para editar, ejecutar pruebas, crear commits o enviar cambios se debe usar Codex con un checkout autorizado del repositorio.

## Limitación importante

La conexión GitHub no crea una copia sincronizada permanente dentro de la memoria del GPT. Recupera contenido autorizado cuando se le solicita. Por eso el documento de contexto debe permanecer dentro del repositorio y el GPT debe recibir la instrucción de leerlo primero.

## Flujo de trabajo recomendado

1. El desarrollador trabaja en una rama.
2. Ejecuta pruebas y formateo.
3. Crea commits descriptivos.
4. Sube la rama a GitHub.
5. Abre un Pull Request.
6. El jefe pide a ChatGPT revisar el PR y explicar impacto, riesgos y pendientes.
7. Se aprueba y fusiona solamente después de la revisión humana.

## Contenido que no debe subirse a ChatGPT ni GitHub

- `.env`
- contraseñas
- claves SSH
- tokens
- `APP_KEY`
- bases de datos reales
- fotografías de estudiantes
- plantillas de huellas o rostros
- correos personales sin necesidad
- logs de producción completos
- respaldos del servidor

## Diferencia entre el ZIP y GitHub

- El ZIP entregado contiene el estado local saneado al 3 de diciembre de 2026.
- GitHub contiene solamente los commits que hayan sido enviados.
- Si hay diferencias, se debe tratar el repositorio como historial oficial y revisar el ZIP como evidencia del trabajo local pendiente.
