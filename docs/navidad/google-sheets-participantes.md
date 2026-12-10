# Conectar los formularios con la hoja de Google

Hoja: https://docs.google.com/spreadsheets/d/1IVEvB2EpOJpN313mZWFSUzwD01ORpCJFNwI3HqYBtYo/edit

Dos formularios escriben en la misma hoja, cada uno en su pestaña:

| Formulario | PHP | Pestaña |
| --- | --- | --- |
| Sorteo navideño (`/navidad/`) | `api/navidad.php` | **Participantes** |
| Banco de temas (`/banco-temas-tesis/`) | `api/banco-temas.php` | **Banco de temas** |

Los dos usan la misma URL y clave, guardadas en `api/sheets-config.php` del hosting (no está en el repositorio).
El sorteo envía sus datos en el campo `fila` y el banco de temas en el campo `banco`; así el Apps Script sabe a qué pestaña va cada uno.

Cada inscripción se guarda en `api/data/sorteo-participantes.csv` del hosting y, una vez hecha esta configuración, también se agrega como fila en la hoja de Google de participantes. Si la hoja falla, la inscripción no se pierde: queda en el CSV y el error se anota en `sheets_errors.log`, en la carpeta temporal del servidor.

## 1. Crear la aplicación en la hoja

1. Abre la hoja de participantes y entra a **Extensiones → Apps Script**.
2. Borra el contenido de `Código.gs` y pega el código del final.
3. Cambia `CLAVE` por una palabra larga y secreta, por ejemplo `HT-sorteo-7Kq2...`.
4. Guarda el proyecto.
5. Ve a **Implementar → Nueva implementación** y elige el tipo **Aplicación web**:
   - **Ejecutar como:** Yo.
   - **Quién tiene acceso:** Cualquier usuario.
6. Pulsa **Implementar**, autoriza los permisos y copia la **URL de la aplicación web**. Termina en `/exec`.

## 2. Ponerla en el hosting

En cPanel, edita `public_html/api/navidad.php`:

```php
const NAV_SHEETS_URL = 'https://script.google.com/macros/s/…/exec';
const NAV_SHEETS_CLAVE = 'la misma clave del paso 1';
```

## 3. Probar

Inscríbete con datos de prueba en `/navidad/`. Debe aparecer una fila nueva en la pestaña **Participantes**. Después borra esa fila y la del CSV.

## Código de Apps Script

```javascript
const CLAVE = 'CAMBIA-ESTA-CLAVE';
const HOJA = 'Participantes';
const COLUMNAS = ['Código', 'Fecha', 'Nombre', 'DNI', 'Correo', 'Celular', 'Distrito', 'Condición académica',
  'Declara requisitos', 'Versión de bases', 'Acepta promociones', 'Especialidad', 'Situación de la tesis'];
const HOJA_BANCO = 'Banco de temas';
const COLUMNAS_BANCO = ['Fecha', 'Nombre', 'WhatsApp', 'Correo', 'Carrera', 'Situación de la tesis',
  'Acepta privacidad', 'Acepta promociones'];

function doPost(e) {
  const datos = JSON.parse(e.postData.contents);
  if (datos.clave !== CLAVE) return respuesta({ ok: false });
  const libro = SpreadsheetApp.getActiveSpreadsheet();

  // Banco de temas: llega en "banco" y va a su propia pestaña
  if (datos.banco) {
    const hb = libro.getSheetByName(HOJA_BANCO) || libro.insertSheet(HOJA_BANCO);
    if (hb.getLastRow() === 0) {
      hb.appendRow(COLUMNAS_BANCO);
      hb.getRange('C:C').setNumberFormat('@'); // WhatsApp como texto
    }
    hb.appendRow(datos.banco.map(String));
    return respuesta({ ok: true });
  }

  // Sorteo navideño: llega en "fila" (igual que antes)
  const hoja = libro.getSheetByName(HOJA) || libro.insertSheet(HOJA);
  if (hoja.getLastRow() === 0) hoja.appendRow(COLUMNAS);
  hoja.appendRow(datos.fila.map(String));
  return respuesta({ ok: true });
}

function respuesta(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}
```

La columna DNI queda vacía: el formulario ya no lo pide (se conserva para no desordenar las filas anteriores).

Los registros del banco de temas también quedan en `api/data/banco-temas-registros.csv`. Los que se hicieron antes de conectar la hoja están solo en ese CSV; si se quieren en la pestaña, se pueden importar a mano (Archivo → Importar).

## Actualizar el Apps Script sin cambiar la URL

Al cambiar el código, **no** uses *Nueva implementación*: eso crea otra URL y el sorteo dejaría de llegar a la hoja.

1. Pega el código nuevo en `Código.gs` y guarda. Mantén tu `CLAVE` actual.
2. **Implementar → Administrar implementaciones**.
3. En la implementación que ya existe, pulsa el lápiz (**Editar**).
4. En **Versión**, elige **Nueva versión** y pulsa **Implementar**.

La URL que termina en `/exec` sigue siendo la misma.

Si el PHP nuevo se sube antes de actualizar el script, no pasa nada grave: el script anterior no reconoce el campo `banco`, da error y no escribe nada en **Participantes**. El registro queda en el CSV y el error en `sheets_errors.log`.
