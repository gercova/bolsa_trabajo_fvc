# PDR — Definición de producto y especificación técnica

## Plataforma web institucional del IESTP "Francisco Vigo Caballero" — Uchiza, San Martín

| Campo | Detalle |
| :--- | :--- |
| **Documento** | Product Definition Report (PDR) |
| **Versión** | 4.0 |
| **Actualización** | 29 de diciembre de 2026 |
| **Sitio de producción** | `https://iestpfranciscovigocaballero.edu.pe` |
| **Plataforma** | PHP 8.3, Laravel 11.51, Inertia.js 3, Vue 3.5, Tailwind CSS 3.4, Vite 8, MySQL 8 |
| **Base del documento** | Revisión del código en el commit `9174bf2` |

## Contenido

1. [Visión del producto](#1-visión-del-producto)
2. [Arquitectura](#2-arquitectura)
3. [Actores, roles y control de acceso](#3-actores-roles-y-control-de-acceso)
4. [Módulos del portal público](#4-módulos-del-portal-público)
5. [Biblioteca virtual](#5-biblioteca-virtual)
6. [Certificación digital](#6-certificación-digital)
7. [Bolsa de trabajo](#7-bolsa-de-trabajo)
8. [Módulos de administración](#8-módulos-de-administración)
9. [Cuentas y portal del estudiante](#9-cuentas-y-portal-del-estudiante)
10. [Servicios internos e integraciones](#10-servicios-internos-e-integraciones)
11. [Importación y exportación de datos](#11-importación-y-exportación-de-datos)
12. [Seguridad](#12-seguridad)
13. [Operación y despliegue](#13-operación-y-despliegue)
14. [Pruebas](#14-pruebas)
15. [Límites y pendientes](#15-límites-y-pendientes)
- [Anexo A. Diccionario de datos](#anexo-a-diccionario-de-datos)
- [Anexo B. Catálogo de rutas](#anexo-b-catálogo-de-rutas)

---

## 1. Visión del producto

### 1.1. Contexto

El IESTP "Francisco Vigo Caballero" es un instituto público de educación superior tecnológica de Uchiza, provincia de Tocache, región San Martín. Ofrece cinco carreras: Producción Agropecuaria, Enfermería Técnica, Administración de Redes y Comunicaciones, Asistencia Administrativa y Manejo Forestal. El propio sistema publica el avance de su proceso de licenciamiento.

### 1.2. Propósito

Reunir en una sola plataforma la información pública, los servicios al estudiante y la gestión del contenido, de modo que el personal pueda mantenerla sin intervenir en el código.

### 1.3. Objetivos

| Objetivo | Módulos que lo atienden |
| :--- | :--- |
| Difundir la oferta académica y captar postulantes. | Inicio, programas de estudio, admisión, CEPRE, matrículas, becas, noticias |
| Cumplir con la transparencia institucional. | Documentos de gestión, estadísticas, inversión y gastos, licenciamiento, TUPA, libro de reclamaciones |
| Dar acceso a material académico. | Biblioteca virtual |
| Favorecer la inserción laboral. | Bolsa de trabajo, solicitudes de vacantes, casos de éxito, aliados |
| Emitir certificados que cualquiera pueda comprobar. | Certificados, firmas y sellos, validación pública |
| Centralizar la administración. | Panel, usuarios, roles, importaciones |

---

## 2. Arquitectura

### 2.1. Vista general

```text
Navegador: Vue 3 + Inertia.js + Tailwind CSS
        │  primera visita: HTML   ·   navegación: JSON de Inertia
        ▼
Laravel 11
  ├─ Middleware: HandleInertiaRequests, CountWebsiteVisits, auth, throttle
  ├─ FormRequests: validación de entrada
  ├─ Controladores: páginas Inertia, vistas Blade, JSON, PDF y Excel
  ├─ Servicios: AcademicLibrary, VirtualDocumentGenerator, QrCode, Decolecta
  └─ Modelos Eloquent
        │                         │                        │
        ▼                         ▼                        ▼
     MySQL 8            storage/app/public         APIs y sitios externos
```

### 2.2. Inventario

| Elemento | Cantidad |
| :--- | ---: |
| Rutas propias | 354 |
| Controladores | 46, más la clase base |
| FormRequests | 49 |
| Modelos | 48 |
| Servicios | 4 |
| Middleware propios | 2 |
| Comandos de consola | 2 |
| Importadores | 7 |
| Clases de exportación | 12, que forman 4 plantillas |
| Páginas Vue | 124, de ellas 86 del panel |
| Layouts / componentes Vue | 2 / 5 |
| Vistas Blade | 19 |
| Migraciones / seeders | 60 / 30 |
| Archivos de prueba | 55 |

### 2.3. Interfaz

- **Inertia.js** entrega a cada página Vue los datos del controlador, sin una API aparte.
- **`PublicLayout.vue`** envuelve el portal y **`AdminLayout.vue`** el panel. Este último muestra un menú para estudiantes y otro para el personal.
- **Datos compartidos** en todas las páginas: datos de la institución, programas activos para el menú, usuario autenticado y mensajes de éxito, error e importación.
- **Editor de texto** CKEditor 5 en noticias y casos de éxito.
- **Vistas Blade** que se mantienen: impresión individual y masiva de certificados, certificados del estudiante, reglamento interno, recuperación de contraseña, formularios de categorías y procedimientos del TUPA, y aviso de documento externo de la biblioteca.

### 2.4. Middleware

| Middleware | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| `HandleInertiaRequests` | Compartir datos comunes. | Agrega la información descrita en 2.3. |
| `CountWebsiteVisits` | Contar visitas al portal. | Suma uno a un contador global por cada GET público. Ignora AJAX, el panel y los archivos. No guarda direcciones IP. |
| `role`, `permission`, `role_or_permission` | Restringir por rol o permiso. | Alias de Spatie registrados, pero sin uso en las rutas actuales. |

### 2.5. Errores

`bootstrap/app.php` convierte los estados 400, 401, 402, 403, 404, 419, 429, 500 y 503 en la página `Error.vue`. Las peticiones que esperan JSON conservan su respuesta original, y en entorno local con depuración activa el error 500 muestra el detalle técnico.

---

## 3. Actores, roles y control de acceso

### 3.1. Actores

| Actor | Qué puede hacer |
| :--- | :--- |
| **Visitante** | Navegar por el portal, validar certificados, registrar reclamos y proponer vacantes. |
| **Estudiante** | Usar la biblioteca, ver sus certificados, consultar el reglamento y actualizar su perfil. |
| **Personal** | Administrar los módulos del panel. |
| **Dirección y administración** | Acceso total, incluidas las operaciones de vaciado. |

### 3.2. Permisos asignados por rol

Definidos en `RoleSeeder`:

| Permiso | Roles, además de Director, Administrador y Admin |
| :--- | :--- |
| `ver-dashboard` | Docente, todos los coordinadores, Administrativo |
| `gestionar-examenes` | Docente, Coordinador de Área |
| `gestionar-programas` | Docente, Coordinador de Área, de Calidad y de Educación Continua |
| `gestionar-tupa` | Coordinador de Calidad, Administrativo |
| `gestionar-reclamos` | Coordinador de Calidad, Administrativo |
| `gestionar-trabajos` | Coordinador de Empleabilidad |
| `gestionar-partners` | Coordinador de Empleabilidad |
| `gestionar-educacion-continua` | Coordinador de Educación Continua |
| `gestionar-investigacion` | Coordinador de Investigación |
| `gestionar-usuarios`, `gestionar-roles`, `gestionar-empresa`, `gestionar-inversiones` | Ninguno más |
| `actualizar-informacion-personal`, `acceder-biblioteca-virtual`, `presentar-solicitudes-administrativas`, `ver-certificados`, `consultar-reglamento-interno` | Estudiante, Student |

Director, Administrador y Admin superan cualquier comprobación de permisos mediante `Gate::before`.

### 3.3. Qué se comprueba hoy

Todas las rutas del panel exigen iniciar sesión. Más allá de eso, el permiso o rol solo se comprueba en estos casos:

| Operación | Comprobación |
| :--- | :--- |
| Vaciar inversión y gastos, completo o por año | Permiso `gestionar-inversiones` |
| Solicitudes de vacantes, todas las acciones | Permiso `gestionar-trabajos` o rol equivalente |
| Importación académica de la biblioteca | Rol Admin, Administrador, Director, Docente o Bibliotecario |
| Editar o eliminar el perfil de otra persona | Permiso `gestionar-usuarios` |
| Panel de resumen | Los estudiantes se redirigen a la biblioteca |
| Lista de certificados | Los estudiantes solo ven los suyos |

En el resto del panel, el menú oculta las opciones a los estudiantes, pero la ruta no comprueba el permiso. Es el principal pendiente de seguridad; ver la [sección 15](#15-límites-y-pendientes).

---

## 4. Módulos del portal público

### 4.1. Inicio

- **Propósito:** presentar el instituto y llevar al visitante a los servicios principales.
- **Funcionamiento:** muestra el carrusel activo en el orden definido, las carreras, los aliados, las tres últimas noticias publicadas y el contador de visitas.
- **Se administra en:** carrusel, programas, aliados y blog.

### 4.2. Nosotros

- **Propósito:** dar a conocer la identidad, la organización y el personal.

| Página | Origen de los datos |
| :--- | :--- |
| Quiénes somos | Misión, visión, principios y valores de los datos institucionales. |
| Historia | Hitos activos, ordenados por año. |
| Organigrama | Estructura presentada en la página. |
| Plana jerárquica | Director, jefaturas según el cargo del usuario y coordinadores de carrera. |
| Plana de docentes | Docentes agrupados por carrera; los que no tienen carrera aparecen como formación transversal. |
| Plana administrativa | Usuarios activos seleccionados por rol o cargo. |
| Consejo de estudiantes | Integrantes por periodo, separados en directiva y secretarías. |
| Locales | Sedes y ambientes. |

- **Regla:** las planas se arman a partir del rol y del **texto del cargo**. Un cargo mal escrito puede dejar a una persona fuera de la página.

### 4.3. Programas de estudio

- **Propósito:** informar sobre cada carrera.
- **Funcionamiento:** el listado muestra las carreras activas en su orden. La ficha reúne descripción, galería o carrusel, competencias, campo laboral, requisitos, módulos e itinerario formativo descargable. Los colores e iconos de cada carrera provienen de sus metadatos.

### 4.4. Admisión y CEPRE

- **Propósito:** publicar el examen de admisión y el ciclo preparatorio.
- **Reglas:**
  - El periodo que se muestra es el primero del año siguiente: durante 2026 se publica `2027-I`. Si no hay registros de ese periodo, se usan los activos disponibles.
  - Primero aparece el examen extraordinario y luego el ordinario.
  - Las vacantes disponibles son las del examen **menos** las de CEPRE, en total y por carrera.
  - Se enlaza el PDF de resultados del examen más reciente que lo tenga.
  - CEPRE muestra además matrícula, cuota mensual, duración y fechas de simulacros. Su costo de inscripción es opcional.

### 4.5. Matrículas

- **Propósito:** comunicar fechas, costos y cupos.
- **Funcionamiento:** lista los cronogramas activos, primero el ordinario y luego el extraordinario, con cupos por carrera. También muestra los registros antiguos de matrícula guardados como convocatorias.

### 4.6. Becas y beneficiarios

- **Propósito:** informar los beneficios y publicar quiénes los obtuvieron.
- **Funcionamiento:** muestra las becas activas con vacantes, descuento y requisitos, y las relaciones de beneficiarios en PDF agrupadas por periodo.

### 4.7. Transparencia

| Página | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| Documentos de gestión | Publicar los instrumentos de gestión. | Documentos activos con su archivo y resolución. |
| Estadísticas | Mostrar la evolución académica. | Totales de admisión, matrícula y titulación por periodo o año, carrera, sexo, ciclo y familia productiva. Se calculan sobre los padrones importados. |
| Inversión y gestión | Informar el uso de los recursos. | Totales por mes, categoría y detalle, con filtro por año. |
| Licenciamiento | Mostrar el avance del proceso. | Fases con estado, porcentaje, hitos y resolución. El avance global es el promedio de las fases activas. |

### 4.8. Libro de reclamaciones

- **Propósito:** recibir quejas y reclamos por vía digital.
- **Funcionamiento:** pide DNI, nombres, correo, asunto y mensaje, con un adjunto opcional en PDF o imagen de hasta 10 MB. Cada reclamo entra como `pendiente`.
- **Protección:** cinco envíos por minuto.

### 4.9. TUPA

- **Propósito:** que cualquier persona conozca los requisitos y costos de un trámite.
- **Funcionamiento:** toma la versión activa con vigencia más reciente y agrupa sus procedimientos por categoría. Cada uno indica código, requisitos, costo, porcentaje de UIT, calificación, plazo y oficina.

### 4.10. Mesa de partes

- **Propósito:** orientar el envío de solicitudes y documentos.
- **Funcionamiento:** con los datos del formulario prepara un mensaje y lo abre en el correo o en WhatsApp para que la persona lo envíe.
- **Límite actual:** el botón de envío del formulario muestra un código y un aviso de éxito, pero **no guarda ni transmite** la solicitud ni el archivo adjunto.

### 4.11. Noticias

- **Propósito:** difundir actividades y comunicados.
- **Funcionamiento:** listado de nueve por página con buscador; el detalle incluye galería, tiempo de lectura y noticias relacionadas. Los borradores responden 404. Las direcciones antiguas `/noticias` redirigen a `/blog`.

### 4.12. Enlaces institucionales

- **Propósito:** reunir portales externos de interés.
- **Funcionamiento:** muestra los enlaces activos con su icono.

### 4.13. Posicionamiento en buscadores

- **Propósito:** facilitar que los buscadores encuentren el portal.
- **Funcionamiento:** `/sitemap.xml` incluye 24 páginas fijas y las fichas de las carreras. Si existe `public/sitemap.xml`, se entrega ese archivo; por eso debe regenerarse con `php artisan sitemap:generate` cuando cambian las carreras. Las noticias no se incluyen.

---

## 5. Biblioteca virtual

### 5.1. Propósito

Dar a estudiantes, docentes y personal un catálogo académico que se lee sin salir de la plataforma, organizado según las carreras del instituto. Reúne documentos propios y publicaciones de acceso abierto importadas de repositorios externos.

### 5.2. Portal del lector

Requiere iniciar sesión.

| Función | Ruta | Funcionamiento |
| :--- | :--- | :--- |
| Portada | `/biblioteca` | Los 12 documentos más vistos, los recientes, hasta 10 favoritos y las últimas lecturas. Filtra por carrera. |
| Búsqueda | `/biblioteca/buscar` | Busca en título, autor, descripción, editorial e ISBN. Filtra por carrera y categoría; 24 resultados por página. |
| Mi biblioteca | `/biblioteca/mi-biblioteca` | Favoritos del usuario, con búsqueda y filtro. |
| Marcar favorito | `/biblioteca/favorito/{book}` | Agrega o quita el documento sin recargar la página. |
| Lector | `/biblioteca/leer/{slug}` | Visor de PDF con pantalla completa, descarga, favorito y seis documentos relacionados. |
| Entrega del archivo | `/biblioteca/stream/{slug}` | Envía el PDF al visor, o como descarga con `?download=1`. |

Los documentos inactivos solo los abren Admin, Administrador, Director, Docente y Bibliotecario.

### 5.3. Cómo se entrega un documento

El visor siempre pide el archivo al propio sistema, que prueba estas opciones en orden:

1. **Archivo local.** Si el PDF ya está en el servidor, se entrega de inmediato.
2. **Descarga y guardado.** Si solo hay un enlace, se busca la dirección directa del PDF, se descarga, se comprueba que sea un PDF válido y se guarda en `library/books`. Si falla y hay un DOI, se busca otra copia de acceso abierto.
3. **Transmisión.** Si no se pudo guardar, el sistema reenvía el contenido desde el origen mientras lo recibe.
4. **Copia virtual.** Si el origen bloquea el acceso, se genera el PDF descrito en 5.6.
5. **Aviso de documento externo.** Como último recurso, se muestra una página con el enlace a la fuente. Si se pidió una descarga, se redirige al origen.

Al abrir el lector, el sistema también corrige enlaces antiguos que apuntaban a una página de presentación en lugar del PDF.

### 5.4. Administración

| Función | Ruta | Funcionamiento |
| :--- | :--- | :--- |
| Libros asignados | `/admin-biblioteca` | Catálogo por carrera, en cuadrícula o lista. |
| Repositorio | `/admin-biblioteca/repositorio` | Alta, edición, activación, eliminación e importación. |
| Lectores | `/admin-biblioteca/lectores` | Lectores únicos, accesos, lecturas por carrera, los cinco documentos más leídos y actividad reciente. |
| Reportes | `/admin-biblioteca/reportes` | Total de documentos, vistas, favoritos y distribución por categoría y carrera. |
| Administradores | `/admin-biblioteca/administradores` | Lista de usuarios con rol administrativo. |
| Copia virtual | `/admin-biblioteca/generar-copia-virtual/{book}` | Genera o reemplaza la copia virtual. |

**Alta manual.** Exige título, autor y categoría. Acepta un PDF de hasta 50 MB, una portada de hasta 4 MB o un enlace externo. Si se indica un enlace, se comprueba que responda y se intenta descargar el PDF. Al eliminar un documento se borran también su archivo y su portada.

### 5.5. Importación académica

**Propósito:** ampliar el catálogo sin cargar documentos uno por uno.

| Fuente | Forma de consulta |
| :--- | :--- |
| OpenAlex | API, solo acceso abierto |
| SciELO, Redalyc, Scopus | A través de OpenAlex; no se consultan directamente |
| DOAJ | API |
| Europe PMC | API |
| Open Library / Internet Archive | API |
| Semantic Scholar | API |
| Crossref | API |
| Google Scholar | Lectura de la página de resultados |

Si se filtra por la categoría Libro, no se consultan DOAJ, Europe PMC ni Semantic Scholar.

**Proceso:**

1. El administrador elige carrera, categoría, fuentes, cantidad (hasta 100) y, si quiere, un tema propio. Sin tema propio se usan los términos definidos para cada carrera.
2. La interfaz divide el trabajo en lotes de hasta 25 documentos y unos 18 segundos. Así ninguna petición supera el tiempo de espera del servidor.
3. En cada lote se consultan las fuentes en paralelo.
4. Se descartan enlaces repetidos, inaccesibles o que no llevan a un PDF, además de archivos que no son publicaciones, como normas para autores o plantillas.
5. Se evita duplicar comparando enlace, título e identificador del artículo. Si el documento ya existe, se completan los datos que falten.
6. Se guarda el PDF. Si el origen lo bloquea, se genera la copia virtual.
7. El proceso termina al alcanzar la cantidad pedida, agotar las fuentes, llegar a 18 lotes o 3 minutos, o cuando el usuario lo detiene. Lo guardado se conserva siempre.

**Resolución de DOI:** Unpaywall, luego Crossref y luego OpenAlex.

### 5.6. Copia virtual

**Propósito:** que un documento siga teniendo una ficha legible aunque el repositorio impida descargarlo.

Es un PDF de dos páginas generado por el sistema: una portada con los datos bibliográficos y un QR hacia la fuente, y una segunda página con el resumen. **No contiene el texto completo de la obra.** Una vez creada, ocupa el lugar del archivo local, por lo que el sistema deja de intentar la descarga del original salvo que se cambie el enlace o se suba el PDF.

### 5.7. Registro de lecturas

Cada apertura del lector suma una vista y guarda usuario, documento, IP, navegador y fecha. Las aperturas repetidas del mismo usuario y documento en 15 minutos cuentan una sola vez. Las descargas no se registran por separado.

### 5.8. Datos

`books` guarda el catálogo, `book_favorites` los favoritos y `library_access_logs` las lecturas. El DOI de los artículos importados puede quedar en el campo `isbn`, porque no existe un campo propio.

---

## 6. Certificación digital

### 6.1. Propósito

Emitir certificados de cursos y eventos, y permitir que cualquier persona compruebe su autenticidad.

### 6.2. Estructura académica

| Módulo | Propósito |
| :--- | :--- |
| **Cursos** (`/admin-cursos`) | Definen el curso o evento, su carrera y el tipo de certificado. |
| **Módulos** (`/admin-modulos`) | Partes de un curso, con créditos. |
| **Itinerarios** (`/admin-itinerarios`) | Contenidos que desarrolla cada módulo. |

### 6.3. Certificados (`/admin-certificados`)

- **Tipos:** `capacitacion`, con temario y condición de participación, y `modular`, con notas por módulo.
- **Formatos especiales:** los cursos de inglés y de oficina inteligente 4.0 tienen diseño propio. Se reconocen por el nombre del curso o evento, su descripción o su tipo.
- **Código:** se genera como `CERT-{DNI}-{número}`.
- **Duplicados:** se busca un certificado previo de la misma persona, el mismo curso o evento y la misma fecha.
- **Notas y temas:** se agregan por certificado.
- **Impresión:** vista de alta resolución con QR, con o sin firmas.
- **Exportación masiva:** por selección, curso, modalidad, estado, participación o fechas. Abre una vista lista para imprimir o guardar como PDF desde el navegador.
- **Eliminación:** individual, por selección o total.

### 6.4. Firmas y sellos (`/admin-firmas-certificados`)

- **Propósito:** definir quién firma cada certificado sin modificar las plantillas.
- **Funcionamiento:** cada firmante tiene nombre, cargo, firma, sello, posición y orden. Puede aplicarse a todos los cursos o a algunos.
- **Reglas:**
  - Solo se imprimen firmantes activos con **firma y sello** cargados.
  - El Director General aparece siempre primero.
  - Los márgenes vacíos de las imágenes se recortan para que todas tengan un tamaño uniforme.
  - La página muestra qué firmantes tendrá cada curso y avisa si falta el Director.

### 6.5. Validación pública (`/validar-certificado`)

- **Propósito:** que empleadores e instituciones verifiquen un certificado sin iniciar sesión.
- **Funcionamiento:** se busca por código o DNI, o se llega escaneando el QR. Solo aparecen certificados activos. La página ofrece también la versión imprimible y resúmenes por año, periodo y curso.
- **Direcciones alternativas:** `/verificar-certificado` y `/verify-certificate`.

---

## 7. Bolsa de trabajo

### 7.1. Portal (`/servicios/bolsa-de-trabajo`)

- **Propósito:** acercar oportunidades a estudiantes y egresados, y dar visibilidad a su perfil.

| Pestaña | Contenido |
| :--- | :--- |
| Ofertas | Vacantes activas con búsqueda y filtros por ubicación y fuente. La postulación se hace en el enlace o correo de la oferta. |
| Estudiantes y egresados | Directorio público con datos de contacto y CV. |
| Casos de éxito | Historias publicadas; las destacadas van primero. |

### 7.2. Solicitudes de vacantes

- **Propósito:** que las empresas propongan vacantes y el instituto controle lo que se publica.
- **Flujo:**
  1. La empresa llena el formulario público, sin necesidad de cuenta.
  2. La solicitud queda `pendiente` en `/admin-solicitudes-vacantes`.
  3. El responsable la **aprueba**, y se crea o reactiva la oferta, o la **rechaza**, y se desactiva la oferta si ya existía. Puede dejar notas.
  4. Si se edita una solicitud aprobada, la oferta publicada se actualiza.
- **Trazabilidad:** se guarda quién revisó y cuándo.

### 7.3. Ofertas laborales (`/admin-trabajos`)

- **Propósito:** administrar las ofertas publicadas.
- **Funcionamiento:** alta, edición, activación, filtro de convocatorias internas, eliminación por selección o filtro y vaciado completo.
- **Búsqueda automática:** consulta Computrabajo Perú y Bumeran Perú con términos de cada carrera. Descarta ofertas de otros países e identifica las repetidas por su enlace. Al actualizar una oferta respeta si el administrador la había desactivado.
- La búsqueda se inicia desde el panel; no está programada.

### 7.4. Casos de éxito (`/admin-casos-exito`)

- **Propósito:** mostrar el impacto de la formación en la vida laboral.
- **Funcionamiento:** guarda egresado, carrera, año, puesto, empresa, cita y relato, con hasta 20 imágenes de 10 MB. Puede publicarse o destacarse. Tiene página propia en `/casos-de-exito/{slug}`.

---

## 8. Módulos de administración

### 8.1. General

| Módulo | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| **Resumen general** | Ver el estado del sistema. | Totales y actividad reciente de usuarios, ofertas, reclamos, admisión, TUPA, documentos, noticias y padrones, más las visitas. |

### 8.2. Admisión

| Módulo | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| **Exámenes y CEPRE** | Mantener las convocatorias. | Periodo, tipo, fechas, costos, vacantes por carrera, PDF de bases y de resultados. En CEPRE se agregan simulacros, matrícula y cuota. Permite cambiar los banners públicos e importar desde Excel. |
| **Matrículas** | Mantener los cronogramas. | Periodo, tipo, costo, fechas y cupos por carrera. Importa desde Excel. |
| **Becas** | Mantener becas y beneficiarios. | Descuento, vacantes y requisitos; las relaciones de beneficiarios se publican en PDF con su resolución. |

### 8.3. Trámite

| Módulo | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| **TUPA** | Mantener los trámites vigentes. | Tres niveles: versión con su vigencia y PDF, categoría y procedimiento. |
| **Documentos** | Publicar documentos de gestión. | Archivo, resolución y vigencia. El activo cuyo título contiene "REGLAMENTO" o "RI" se usa como reglamento interno. |

### 8.4. Personas

| Módulo | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| **Usuarios** | Administrar cuentas. | Búsqueda y filtros, alta, edición, activación, cambio de contraseña, importación y eliminación masiva. El DNI se puede consultar en RENIEC mediante Decolecta. Si no se indica contraseña, se usa el DNI. |
| **Plana docente** | Asignar docentes a carreras. | Una asignación por docente y carrera, con especialidad y marca de coordinador. Alimenta las páginas públicas. |
| **Consejo estudiantil** | Mantener a los representantes. | Integrante, carrera, cargo y periodo. |

**Protecciones al eliminar usuarios:** nadie puede eliminar su propia cuenta desde este módulo ni dejar el sistema sin administradores. La eliminación por filtros muestra antes la cantidad afectada.

### 8.5. Empresa

| Módulo | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| **Datos institucionales** | Mantener la identidad del instituto. | RUC, contacto, redes, misión, visión, logotipo, mapa y representante. Se usan en todo el portal. |
| **Carrusel principal** | Destacar mensajes en la portada. | Imagen, textos, dos botones y orden. |
| **Historia** | Contar la trayectoria. | Hitos con años, imagen y orden. |
| **Aliados** | Mostrar convenios. | Empresa, logotipo y enlace. |
| **Enlaces institucionales** | Mantener el directorio externo. | Nombre, dirección e icono. |
| **Áreas** | Describir la organización. | Nombre, carrera asociada y responsable. Se usan como área encargada en admisión. |

### 8.6. Programas de estudio

| Sección | Propósito |
| :--- | :--- |
| Ficha | Nombre, descripción, logotipo, itinerario en PDF, orden y estado. |
| Galería | Imágenes, imagen principal y activación del carrusel. |
| Competencias | Lo que el egresado sabrá hacer. |
| Campo laboral | Dónde podrá trabajar. |
| Requisitos | Lo que se pide para ingresar. |
| Módulos | Certificaciones modulares de la carrera. |
| Metadatos | Colores, iconos y etiquetas de la ficha pública. |

### 8.7. Contenido

| Módulo | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| **Blog** | Publicar noticias. | Editor de texto, hasta 20 imágenes de 10 MB, imagen principal y estado de borrador o publicado. |

### 8.8. Transparencia

| Módulo | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| **Reclamos** | Atender el libro de reclamaciones. | Búsqueda, detalle y estados `pendiente`, `leido`, `respondido` y `cerrado`. El sistema no envía la respuesta al ciudadano. |
| **Estadísticas** | Mantener el padrón de admisión y matrícula. | Registro manual o importación. |
| **Títulos** | Mantener el padrón de titulados. | Registro manual o importación, con los datos del registro ante MINEDU. |
| **Licenciamiento** | Informar el avance del proceso. | Fases con hitos, porcentaje, resolución y archivo. Solo una puede ser la etapa actual. |
| **Inversión y gastos** | Publicar los movimientos. | Se cargan por importación. Se pueden eliminar uno a uno, por año o todos. |

### 8.9. Seguridad

| Módulo | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| **Roles** | Definir los permisos de cada rol. | Alta, edición y eliminación de roles con sus permisos. Ver el alcance real en [3.3](#33-qué-se-comprueba-hoy). |

---

## 9. Cuentas y portal del estudiante

| Función | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| **Registro** | Activar la cuenta de un miembro del instituto. | Solo para DNI que ya figuran en el padrón de usuarios. La persona completa su correo personal, contraseña y, si quiere, su CV. |
| **Inicio de sesión** | Acceder al sistema. | Con DNI, correo institucional o personal. Las cuentas inactivas no pueden entrar. El personal va al panel; los demás, a la biblioteca. |
| **Recuperación** | Restablecer la contraseña. | Enlace enviado por correo. |
| **Perfil** | Mantener los datos propios. | Datos personales, foto de hasta 2 MB y CV en PDF de hasta 5 MB. |
| **Mis certificados** | Consultar los certificados propios. | Lista filtrada por usuario. |
| **Reglamento interno** | Consultar la norma vigente. | Lectura y descarga. |

Al iniciar sesión, a un estudiante se le vuelven a asignar los permisos de su rol y se le retira cualquier rol administrativo que tuviera.

---

## 10. Servicios internos e integraciones

| Servicio | Propósito | Funcionamiento |
| :--- | :--- | :--- |
| `AcademicLibraryService` | Alimentar la biblioteca. | Consulta fuentes, resuelve enlaces y DOI, valida, descarga y evita duplicados. Ver [5.5](#55-importación-académica). |
| `VirtualDocumentGeneratorService` | Crear la copia virtual. | Compone el PDF directamente, sin librerías externas. |
| `QrCodeService` | Generar los códigos QR. | Produce SVG en PHP, sin enviar datos a terceros. |
| `DecolectaService` | Consultar nombres por DNI. | Llama a la API de Decolecta y busca coincidencias en usuarios y estudiantes. Requiere `DECOLECTA_API_TOKEN`. |
| `HtmlSanitizer` (`app/Support`) | Limpiar el texto enriquecido. | Se aplica a noticias y casos de éxito antes de guardar. |

| Integración externa | Módulo |
| :--- | :--- |
| OpenAlex, DOAJ, Europe PMC, Open Library, Semantic Scholar, Crossref, Unpaywall, Google Scholar | Biblioteca virtual |
| Computrabajo Perú, Bumeran Perú | Bolsa de trabajo |
| Decolecta (RENIEC) | Usuarios |

Google Scholar y los portales de empleo se consultan leyendo sus páginas: un cambio en su diseño o un bloqueo puede dejar de devolver resultados.

---

## 11. Importación y exportación de datos

Los archivos de importación aceptan XLSX, XLS y CSV.

| Datos | Plantilla descargable | Particularidades |
| :--- | :---: | :--- |
| Admisión y CEPRE | Sí | Reconoce encabezados, crea o actualiza convocatorias y sus vacantes, e informa errores por fila. |
| Matrículas | Sí | Cronogramas y cupos por carrera. |
| Certificados | Sí | Si el DNI no existe, crea el usuario con el DNI como contraseña. El curso debe existir. |
| Usuarios | Sí | Genera el correo institucional si falta y normaliza cargo y rol. |
| Estudiantes | No | Padrón de admisión y matrícula. |
| Títulos | No | Padrón de titulados. |
| Inversión y gastos | No | Movimientos en las columnas A a J. |

Los certificados se exportan como vista imprimible; no existe exportación de los demás módulos.

---

## 12. Seguridad

### 12.1. Medidas presentes

| Medida | Detalle |
| :--- | :--- |
| Contraseñas | Almacenadas con hash. |
| Inicio de sesión | Cinco intentos por cuenta e IP, y diez por IP, por minuto. Campo trampa contra robots y registro de intentos. |
| Límites de envío | Reclamos, recuperación y restablecimiento: 5 por minuto. Registro: 6 por minuto. |
| Formularios | Protección CSRF de Laravel y validación en el servidor. |
| Texto enriquecido | Limpieza de HTML en noticias y casos de éxito. |
| Archivos | Tipos y tamaños validados. La ruta alternativa `/storage` impide salir de la carpeta pública. |
| HTTPS | Forzado en producción. |

### 12.2. Consideraciones

- Los archivos del disco público, incluidos CV, adjuntos de reclamos y PDF de la biblioteca, se pueden abrir sin iniciar sesión si se conoce su dirección.
- Las descargas de la biblioteca no verifican el certificado TLS del sitio de origen.
- Los CV y datos de contacto del directorio de egresados son públicos por diseño. Conviene contar con el consentimiento de cada titular.

---

## 13. Operación y despliegue

### 13.1. Variables de entorno

| Variable | Valor recomendado en producción |
| :--- | :--- |
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_URL` | `https://iestpfranciscovigocaballero.edu.pe` |
| `APP_TIMEZONE`, `APP_LOCALE` | `America/Lima`, `es` |
| `DB_CONNECTION` | `mysql`; varias consultas dependen de este motor |
| `MAIL_*` | Servidor SMTP del instituto |
| `DECOLECTA_API_TOKEN` | Token del servicio |

### 13.2. Pasos

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan sitemap:generate
```

### 13.3. Comandos propios

| Comando | Propósito |
| :--- | :--- |
| `sitemap:generate {--url=}` | Genera `public/sitemap.xml`. |
| `scrape:jobs {source_url} {source_name}` | Extrae ofertas de una dirección concreta. |

No hay tareas programadas ni trabajos en cola propios.

### 13.4. Mantenimiento

- Respaldar la base de datos y `storage/app/public`.
- Vigilar el espacio en disco: la biblioteca guarda cada PDF que logra descargar.
- Revisar que las cuentas creadas por los seeders no existan en producción.

---

## 14. Pruebas

El proyecto usa PHPUnit 11 y tiene 55 archivos de prueba.

| Área | Archivos principales |
| :--- | :--- |
| Biblioteca | `LibraryModuleTest`, `LibraryAcademicBulkImportTest`, `AcademicLibraryServiceTest` |
| Certificados | `CertificateFormatAndValidationTest`, `AdminCertificateSignatureTest`, `ValidateCertificatePertinentSearchTest` |
| Bolsa de trabajo | `JobVacancySubmissionTest`, `AdminJobsBulkActionsTest`, `SuccessStoryManagementTest` |
| Admisión y becas | `AdminAdmissionTest`, `CeprePublicTest`, `AdmissionAndEnrollmentExcelImportTest`, `ScholarshipBeneficiariesFeatureTest` |
| Usuarios y acceso | `UserCreateTest`, `UserBulkImportTest`, `UserBulkDeleteTest`, `StudentLoginTest`, carpeta `Auth` |
| Transparencia y trámites | `TransparencyPublicTest`, `AccountBalanceManagementTest`, `AdminLicensingTest`, `AdminTupaTest`, `ClaimTest` |
| Portal | `AboutUsPublicTest`, `BlogManagementTest`, `SeoIndexingTest`, `SpaErrorPagesTest` |

**Advertencia:** `phpunit.xml` no define una base propia y 26 archivos aplican `RefreshDatabase`, que borra todas las tablas. Sin un `.env.testing` con una base MySQL exclusiva, las pruebas se ejecutan sobre la base del `.env`.

---

## 15. Límites y pendientes

| Prioridad | Pendiente | Situación actual |
| :--- | :--- | :--- |
| Alta | Comprobar permisos en las rutas del panel | La mayoría solo exige iniciar sesión. |
| Alta | Registrar los envíos de mesa de partes | El formulario confirma el envío, pero no guarda nada. |
| Alta | Separar la base de datos de pruebas | Las pruebas pueden borrar la base de desarrollo. |
| Media | Proteger archivos personales | CV y adjuntos están en el disco público. |
| Media | Limitar el formulario público de vacantes | No tiene límite de envíos. |
| Media | Corregir el detalle de estadísticas y títulos | Las rutas `ver` usan vistas Blade que ya no existen. |
| Media | Notificar la respuesta de los reclamos | El cambio de estado no avisa al ciudadano. |
| Baja | Registrar las descargas de la biblioteca | Existe el contador, pero no se actualiza. |
| Baja | Agregar un campo DOI a los libros | Se guarda en `isbn`. |
| Baja | Programar la búsqueda de empleos y el sitemap | Se ejecutan a mano. |
| Baja | Retirar elementos sin uso | Tablas `collaborators` y `payment_schedule`, y `Admin\LibraryController@streamDocument`. |

---

## Anexo A. Diccionario de datos

Tablas, campos asignables y relaciones de cada modelo. Se omiten la clave `id` y las fechas automáticas.

### A.1. Institución

| Modelo | Tabla | Campos | Relaciones |
| :--- | :--- | :--- | :--- |
| `Enterprise` | `enterprise` | `ruc`, `company_name`, `trade_name`, `legal_representative_dni`, `legal_representative`, `address`, `city`, `business_sector`, `phrase`, `description`, `vision`, `mission`, `phone_number_1`, `phone_number_2`, `email`, `facebook_link`, `linkedin_link`, `twitter_link`, `instagram_link`, `whatsapp_link`, `principles`, `values`, `color`, `logo_path`, `favicon_path`, `complaints_book_path`, `google_maps_iframe` | — |
| `Area` | `area` | `name`, `program_id`, `description`, `details`, `user_id` | `program`, `user` |
| `Charge` | `charges` | `name`, `higher_position_id` | `user` |
| `DocumentType` | `document_type` | `name`, `abreviation`, `is_active` | `users`, `studentRecords` |
| `HistoricalReview` | `historical_reviews` | `title`, `description`, `image_path`, `start_year`, `end_year`, `order`, `is_active` | — |
| `InstitutionalCarousel` | `institutional_carousels` | `tag`, `tag_icon`, `tag_color`, `title`, `highlight_text`, `description`, `primary_button_text`, `primary_button_url`, `primary_button_icon`, `secondary_button_text`, `secondary_button_url`, `secondary_button_icon`, `indicator_label`, `order`, `is_active` | `image`, `images` |
| `Partner` | `partners` | `company`, `link`, `image_url`, `is_active` | — |
| `ExternalInstitutionalLink` | `external_institutional_links` | `name`, `link`, `icon`, `is_active` | — |
| `VisitorCounter` | `visitor_counters` | `key`, `views_count`, `last_visit_at` | — |

### A.2. Usuarios

| Modelo | Tabla | Campos | Relaciones |
| :--- | :--- | :--- | :--- |
| `User` | `users` | `document_type_id`, `dni`, `names`, `birthdate`, `mother_tongue`, `phone`, `address`, `sex`, `ubigeo`, `email`, `personal_email`, `photo_profile`, `cv_file`, `role`, `job_position`, `charge_id`, `password`, `is_active` | `documentType`, `areas`, `roleDetails`, `primaryRoleDetail`, `studentCouncils`, `favoriteBooks`, `libraryAccessLogs`, `certificates` |
| `UserRoleDetail` | `user_roles_details` | `user_id`, `program_id`, `is_coordinator`, `specialty`, `is_active` | `user`, `program` |
| `StudentCouncil` | `student_councils` | `user_id`, `study_program_id`, `name`, `position`, `academic_period`, `is_active` | `user`, `studyProgram` |

### A.3. Programas de estudio

| Modelo | Tabla | Campos | Relaciones |
| :--- | :--- | :--- | :--- |
| `StudyProgram` | `study_programs` | `name`, `slug`, `logo_path`, `training_itinerary_path`, `description`, `carousel_alt_text`, `enable_carousel`, `details`, `icon`, `accent`, `bg_badge`, `tag`, `color_bar`, `glow_class`, `badge_class`, `accent_text`, `bullet_class`, `icon_bg_class`, `border_hover_class`, `badge_module_class`, `sidebar_icon_class`, `cta_bg_class`, `bar_color_class`, `order`, `is_active` | `modules`, `images`, `admissionDetails`, `teacherDetails`, `meta`, `competencies`, `jobFields`, `requirements` |
| `ProgramMeta` | `program_metas` | `study_program_id`, `icon`, `accent`, `bg_badge`, `tag`, `color_bar`, `glow_class`, `badge_class`, `accent_text`, `bullet_class`, `icon_bg_class`, `border_hover_class`, `badge_module_class`, `sidebar_icon_class`, `cta_bg_class`, `bar_color_class` | `studyProgram` |
| `ProgramCompetency` | `program_competencies` | `study_program_id`, `title`, `description`, `icon`, `order`, `is_active` | `studyProgram` |
| `ProgramJobField` | `program_job_fields` | `study_program_id`, `description`, `order`, `is_active` | `studyProgram` |
| `ProgramRequirement` | `program_requirements` | `study_program_id`, `description`, `order`, `is_active` | `studyProgram` |
| `ModularCertification` | `modular_certification` | `module`, `model_type`, `program_id`, `is_active` | `modelType`, `studyProgram` |

### A.4. Admisión, matrícula y becas

| Modelo | Tabla | Campos | Relaciones |
| :--- | :--- | :--- | :--- |
| `Admission` | `admission` | `activity`, `period`, `total_vacancies`, `observation`, `exam_date`, `mock_exam_dates`, `inscription_start_date`, `inscription_end_date`, `url_pdf`, `results_url_pdf`, `price`, `monthly_fee`, `tuition_fee`, `duration`, `indications`, `type`, `process`, `area_id`, `is_active` | `area`, `admissionDetail` |
| `AdmissionDetail` | `admission_details` | `admission_id`, `program_id`, `vacancies` | `admission`, `program` |
| `AdmissionRequirement` | `admission_requirements` | `requirement`, `is_active` | — |
| `EnrollmentSchedule` | `enrollment_schedules` | `academic_period`, `enrollment_type`, `enrollment_fee`, `start_date`, `end_date`, `observations`, `is_active` | `details` |
| `EnrollmentScheduleDetail` | `enrollment_schedule_details` | `enrollment_schedule_id`, `program_id`, `available_slots`, `observations` | `schedule`, `program` |
| `Scholarship` | `scholarships` | `name`, `slug`, `description`, `vacancies`, `discount_percentage`, `discount_details`, `requirements`, `icon`, `sort_order`, `is_active` | — |
| `ScholarshipBeneficiary` | `scholarship_beneficiaries` | `academic_period`, `title`, `description`, `resolution_number`, `file_path`, `file_size`, `publication_date`, `scholarship_id`, `is_active`, `sort_order` | `scholarship` |

### A.5. Certificación

| Modelo | Tabla | Campos | Relaciones |
| :--- | :--- | :--- | :--- |
| `Course` | `courses` | `name`, `description`, `certificate_type`, `study_program_id`, `event_name`, `is_active` | `studyProgram`, `modules`, `itineraries`, `certificates`, `certificateSignatures` |
| `Module` | `modules` | `course_id`, `name`, `credits`, `is_active` | `course`, `itineraries`, `certificateDetails` |
| `Itinerary` | `itineraries` | `course_id`, `module_id`, `name`, `is_active` | `course`, `module` |
| `Certificate` | `certificates` | `code`, `user_id`, `course_id`, `certificate_type`, `participation_type`, `event_name`, `study_program_id`, `institution_name`, `city`, `certificate_code`, `description`, `start_date`, `end_date`, `duration`, `modality`, `issue_date`, `is_active`, `download_count` | `course`, `studyProgram`, `user`, `details` |
| `CertificateDetail` | `certificate_details` | `certificate_id`, `module_id`, `topic_name`, `order`, `score`, `is_active` | `certificate`, `module` |
| `CertificateSignature` | `certificate_signatures` | `role_key`, `signer_name`, `position_title`, `institution_label`, `seal_path`, `signature_path`, `seal_position`, `applies_to_all_courses`, `display_order`, `is_active` | `courses` |

### A.6. Biblioteca virtual

| Modelo | Tabla | Campos | Relaciones |
| :--- | :--- | :--- | :--- |
| `Book` | `books` | `title`, `slug`, `author`, `study_program_id`, `category`, `description`, `publisher`, `publication_year`, `edition`, `pages`, `isbn`, `language`, `cover_image`, `file_path`, `file_size`, `external_url`, `rating`, `views_count`, `downloads_count`, `is_active`, `created_by` | `studyProgram`, `creator`, `favorites`, `favoritedBy`, `accessLogs` |
| `BookFavorite` | `book_favorites` | `user_id`, `book_id` | `user`, `book` |
| `LibraryAccessLog` | `library_access_logs` | `user_id`, `book_id`, `access_type`, `ip_address`, `user_agent`, `created_at` | `user`, `book` |

### A.7. Bolsa de trabajo

| Modelo | Tabla | Campos | Relaciones |
| :--- | :--- | :--- | :--- |
| `JobOffer` | `job_offers` | `title`, `company`, `location`, `description`, `url`, `source`, `is_active` | — |
| `JobVacancySubmission` | `job_vacancy_submissions` | `title`, `company`, `company_ruc`, `contact_name`, `contact_email`, `contact_phone`, `location`, `study_program_id`, `modality`, `contract_type`, `salary_range`, `application_deadline`, `application_url`, `description`, `status`, `review_notes`, `reviewed_by`, `reviewed_at`, `job_offer_id` | `studyProgram`, `reviewer`, `jobOffer` |
| `SuccessStory` | `success_stories` | `title`, `slug`, `student_name`, `study_program_id`, `graduation_year`, `current_position`, `company`, `quote`, `content`, `details`, `is_featured`, `is_published` | `studyProgram`, `images` |

### A.8. Transparencia y trámites

| Modelo | Tabla | Campos | Relaciones |
| :--- | :--- | :--- | :--- |
| `StudentRecord` | `student_records` | `document_type_id`, `document`, `last_name_father`, `last_name_mother`, `names`, `birthdate`, `gender`, `mother_tongue`, `email`, `phone`, `pais_procedencia`, `ubigeo_ie`, `region_ie`, `province_ie`, `district_ie`, `institution_type_ie`, `modular_code_ie`, `institution_name_ie`, `management_type_ie`, `year_graduation`, `region`, `province`, `district`, `codigo_modular`, `nombre_institucion`, `tipo_gestion`, `academic_period`, `study_program`, `modality`, `modality_type`, `headquarters`, `route_type`, `shift`, `score`, `situation`, `cycle`, `enrollment_status`, `period_status`, `record_type`, `registration_date` | `documentType` |
| `DegreeRecord` | `degree_records` | `record_number`, `modular_code`, `institution_name`, `management_type`, `department`, `study_program`, `mention`, `formative_level`, `productive_family`, `document_type`, `document_number`, `full_names`, `birth_date`, `gender`, `graduation_date`, `institutional_registration_number`, `diploma_issue_date`, `minedu_registration_date`, `generated_title_code`, `file_number`, `registration_type`, `specialist_user`, `diploma_type` | — |
| `AccountBalance` | `account_balances` | `month`, `date`, `receipt_number`, `client`, `description`, `category`, `program_code`, `program_name`, `amount`, `reason` | — |
| `LicensingPhase` | `licensing_phases` | `phase_number`, `title`, `subtitle`, `code`, `stage_tag`, `status`, `is_current`, `progress_percentage`, `description`, `milestones`, `resolution_number`, `legal_basis`, `start_date`, `end_date`, `estimated_date`, `file_path`, `external_link`, `order`, `is_active` | — |
| `ManagementDocument` | `management_documents` | `title`, `description`, `details`, `file_path`, `resolution_document_path`, `validity_period`, `is_active` | — |
| `Claim` | `claims` | `dni`, `names`, `email`, `subject`, `message`, `file_path`, `status` | — |
| `Tupa` | `tupa` | `title`, `description`, `file_path`, `effective_start_date`, `effective_end_date`, `is_active` | `procedures` |
| `TupaCategory` | `tupa_categories` | `name`, `icon`, `is_active` | `procedures` |
| `TupaProcedure` | `tupa_procedures` | `tupa_id`, `category_id`, `code`, `name`, `description`, `requirements`, `cost`, `uit_percent`, `qualification`, `duration`, `office`, `is_active` | `category`, `tupa` |

### A.9. Contenido

| Modelo | Tabla | Campos | Relaciones |
| :--- | :--- | :--- | :--- |
| `Blog` | `blogs` | `title`, `slug`, `content`, `details`, `is_published` | `images` |
| `Image` | `images` | `path`, `is_main`, `imageable_id`, `imageable_type` | `imageable` |

**Tablas sin modelo propio:** `ubigeo_region`, `ubigeo_province`, `ubigeo_district`, `certificate_signature_course` (relación entre firmas y cursos), `collaborators`, `payment_schedule`, las de roles y permisos de Spatie, y las de sesión, caché, colas y recuperación de contraseña de Laravel.

---

## Anexo B. Catálogo de rutas

Rutas propias de la aplicación, agrupadas por prefijo. "Varios" indica que responde a cualquier método, como ocurre en las redirecciones.

### B.1. Portal público (40)

| Método | Ruta | Nombre | Sesión |
| :--- | :--- | :--- | :---: |
| GET | `/` | `inicio` | No |
| GET | `/admision-y-matricula/cepre-fvc` | `cepre-fvc` | No |
| GET | `/admision-y-matricula/examen-de-admision` | `examen-de-admision` | No |
| GET | `/admision-y-matricula/matriculas` | `matriculas` | No |
| GET | `/admision-y-matriculas/becas-y-creditos` | `becas-y-creditos` | No |
| Varios | `/becas-y-creditos` | — | No |
| GET | `/blog` | `blog.index` | No |
| GET | `/blog/{blog}` | `blog.show` | No |
| GET | `/casos-de-exito/{successStory}` | `success-stories.show` | No |
| GET | `/nosotros/consejo-de-estudiantes` | `consejo-de-estudiantes` | No |
| GET | `/nosotros/historia` | `historia` | No |
| GET | `/nosotros/locales` | `locales` | No |
| GET | `/nosotros/organigrama-institucional` | `organigrama-institucional` | No |
| GET | `/nosotros/plana-administrativa` | `plana-administrativa` | No |
| GET | `/nosotros/plana-de-docentes` | `plana-de-docentes` | No |
| GET | `/nosotros/plana-jerarquica` | `plana-jerarquica` | No |
| GET | `/nosotros/quienes-somos` | `quienes-somos` | No |
| Varios | `/noticias` | — | No |
| GET | `/noticias/{slug}` | — | No |
| GET | `/programas-de-estudios` | `programas-de-estudio` | No |
| GET | `/programas-de-estudios/{program}` | `programas-de-estudio.detalle` | No |
| Varios | `/robot.txt` | — | No |
| GET | `/servicios/bolsa-de-trabajo` | `bolsa-de-trabajo` | No |
| POST | `/servicios/bolsa-de-trabajo/solicitudes` | `job-submissions.store` | No |
| GET | `/servicios/enlaces-institucionales` | `enlaces-institucionales` | No |
| GET | `/sitemap.xml` | `sitemap` | No |
| GET | `/storage/{path}` | `storage.fallback` | No |
| Varios | `/study-programs` | — | No |
| GET | `/tramites/mesa-de-partes` | `mesa-de-partes` | No |
| GET | `/tramites/tupa` | `tupa` | No |
| GET | `/transparencia/documentos-de-gestion` | `documentos-de-gestion` | No |
| GET | `/transparencia/estadisticas` | `estadisticas` | No |
| GET | `/transparencia/inversion-y-gestion` | `inversion-y-gestion` | No |
| GET | `/transparencia/libro-de-reclamaciones` | `libro-de-reclamaciones` | No |
| POST | `/transparencia/libro-de-reclamaciones` | `libro-de-reclamaciones.store` | No |
| GET | `/transparencia/licenciamiento` | `licenciamiento` | No |
| GET | `/validar-certificado/{certificate_code?}` | `validar-certificado` | No |
| GET | `/validar-certificado/{certificate_code}/imprimir` | `validar-certificado.print` | No |
| GET | `/verificar-certificado/{certificate_code?}` | `verificar.certificado` | No |
| GET | `/verify-certificate/{certificate_code?}` | `verify.certificate` | No |

### B.2. Biblioteca virtual (7)

| Método | Ruta | Nombre | Sesión |
| :--- | :--- | :--- | :---: |
| GET | `/biblioteca` | `biblioteca.index` | Sí |
| GET | `/biblioteca/buscar` | `biblioteca.search` | Sí |
| POST | `/biblioteca/favorito/{book}` | `biblioteca.favorite.toggle` | Sí |
| GET | `/biblioteca/leer/{book}` | `biblioteca.read` | Sí |
| GET | `/biblioteca/mi-biblioteca` | `biblioteca.favorites` | Sí |
| GET | `/biblioteca/stream/{book}` | `biblioteca.stream` | Sí |
| GET | `/library/stream/{book}` | `library.stream` | Sí |

### B.3. Cuentas (16)

| Método | Ruta | Nombre | Sesión |
| :--- | :--- | :--- | :---: |
| GET | `/confirm-password` | `password.confirm` | Sí |
| POST | `/confirm-password` | — | Sí |
| POST | `/email/verification-notification` | `verification.send` | Sí |
| GET | `/forgot-password` | `password.request` | No |
| POST | `/forgot-password` | `password.email` | No |
| GET | `/login` | `login` | No |
| POST | `/login` | — | No |
| POST | `/logout` | `logout` | Sí |
| PUT | `/password` | `password.update` | Sí |
| GET | `/register` | `register` | No |
| POST | `/register` | — | No |
| GET, POST | `/register/verify-dni` | `register.verify-dni` | No |
| POST | `/reset-password` | `password.store` | No |
| GET | `/reset-password/{token}` | `password.reset` | No |
| GET | `/verify-email` | `verification.notice` | Sí |
| GET | `/verify-email/{id}/{hash}` | `verification.verify` | Sí |

### B.4. Panel de administración (291)

| Método | Ruta | Nombre | Sesión |
| :--- | :--- | :--- | :---: |
| GET | `/admin-areas` | `admin.areas.index` | Sí |
| GET | `/admin-areas/crear` | `admin.areas.create` | Sí |
| GET | `/admin-areas/editar/{area}` | `admin.areas.edit` | Sí |
| PUT | `/admin-areas/editar/{area}` | `admin.areas.update` | Sí |
| POST | `/admin-areas/guardar` | `admin.areas.store` | Sí |
| DELETE | `/admin-areas/{area}` | `admin.areas.destroy` | Sí |
| GET | `/admin-biblioteca` | `admin.library.index` | Sí |
| GET | `/admin-biblioteca/administradores` | `admin.library.administrators` | Sí |
| GET | `/admin-biblioteca/editar/{book}` | `admin.library.edit` | Sí |
| PUT | `/admin-biblioteca/editar/{book}` | `admin.library.update` | Sí |
| PATCH | `/admin-biblioteca/estado/{book}` | `admin.library.toggle-status` | Sí |
| POST | `/admin-biblioteca/generar-copia-virtual/{book}` | `admin.library.generate-virtual-copy` | Sí |
| POST | `/admin-biblioteca/guardar` | `admin.library.store` | Sí |
| POST | `/admin-biblioteca/importar-academicos` | `admin.library.fetch-academic` | Sí |
| GET | `/admin-biblioteca/lectores` | `admin.library.readers` | Sí |
| GET | `/admin-biblioteca/libros` | `admin.library.books.index` | Sí |
| GET | `/admin-biblioteca/reportes` | `admin.library.reports` | Sí |
| GET | `/admin-biblioteca/repositorio` | `admin.library.repository` | Sí |
| DELETE | `/admin-biblioteca/{book}` | `admin.library.destroy` | Sí |
| GET | `/admin-blogs` | `admin.blogs.index` | Sí |
| GET | `/admin-blogs/crear-blog` | `admin.blogs.create` | Sí |
| GET | `/admin-blogs/editar-blog/{blog}` | `admin.blogs.edit` | Sí |
| PUT | `/admin-blogs/editar-blog/{blog}` | `admin.blogs.update` | Sí |
| PATCH | `/admin-blogs/estado/{blog}` | `admin.blogs.toggle-status` | Sí |
| POST | `/admin-blogs/guardar` | `admin.blogs.store` | Sí |
| DELETE | `/admin-blogs/{blog}` | `admin.blogs.destroy` | Sí |
| GET | `/admin-carrusel` | `admin.carousel.index` | Sí |
| GET | `/admin-carrusel/crear` | `admin.carousel.create` | Sí |
| GET | `/admin-carrusel/editar/{carousel}` | `admin.carousel.edit` | Sí |
| PUT | `/admin-carrusel/editar/{carousel}` | `admin.carousel.update` | Sí |
| PATCH | `/admin-carrusel/estado/{carousel}` | `admin.carousel.toggle-status` | Sí |
| POST | `/admin-carrusel/guardar` | `admin.carousel.store` | Sí |
| DELETE | `/admin-carrusel/{carousel}` | `admin.carousel.destroy` | Sí |
| GET | `/admin-casos-exito` | `admin.success-stories.index` | Sí |
| GET | `/admin-casos-exito/crear` | `admin.success-stories.create` | Sí |
| PATCH | `/admin-casos-exito/estado/{successStory}` | `admin.success-stories.toggle-status` | Sí |
| POST | `/admin-casos-exito/guardar` | `admin.success-stories.store` | Sí |
| PUT | `/admin-casos-exito/{successStory}` | `admin.success-stories.update` | Sí |
| DELETE | `/admin-casos-exito/{successStory}` | `admin.success-stories.destroy` | Sí |
| GET | `/admin-casos-exito/{successStory}/editar` | `admin.success-stories.edit` | Sí |
| GET | `/admin-certificados` | `admin.certificates.index` | Sí |
| POST | `/admin-certificados` | `admin.certificates.store` | Sí |
| GET | `/admin-certificados/buscar-estudiantes` | `admin.certificates.search-students` | Sí |
| DELETE | `/admin-certificados/detalles/{detail}` | `admin.certificates.details.destroy` | Sí |
| POST | `/admin-certificados/eliminar-masivo` | `admin.certificates.bulk-delete` | Sí |
| DELETE | `/admin-certificados/eliminar-todos` | `admin.certificates.delete-all` | Sí |
| POST | `/admin-certificados/eliminar-todos` | `admin.certificates.delete-all.post` | Sí |
| PATCH | `/admin-certificados/estado/{certificate}` | `admin.certificates.toggle-status` | Sí |
| GET, POST | `/admin-certificados/exportar-pdf` | `admin.certificates.bulk-export-pdf` | Sí |
| POST | `/admin-certificados/importar` | `admin.certificates.import` | Sí |
| GET | `/admin-certificados/plantilla` | `admin.certificates.template` | Sí |
| GET | `/admin-certificados/{certificate}` | `admin.certificates.show` | Sí |
| PUT | `/admin-certificados/{certificate}` | `admin.certificates.update` | Sí |
| DELETE | `/admin-certificados/{certificate}` | `admin.certificates.destroy` | Sí |
| POST | `/admin-certificados/{certificate}/detalles` | `admin.certificates.details.store` | Sí |
| GET | `/admin-certificados/{certificate}/imprimir` | `admin.certificates.print` | Sí |
| Varios | `/admin-certificates` | — | Sí |
| GET | `/admin-consejo-estudiantil` | `admin.student-council.index` | Sí |
| PATCH | `/admin-consejo-estudiantil/estado/{studentCouncil}` | `admin.student-council.toggle-status` | Sí |
| POST | `/admin-consejo-estudiantil/guardar` | `admin.student-council.store` | Sí |
| PUT | `/admin-consejo-estudiantil/{studentCouncil}` | `admin.student-council.update` | Sí |
| DELETE | `/admin-consejo-estudiantil/{studentCouncil}` | `admin.student-council.destroy` | Sí |
| GET | `/admin-cursos` | `admin.courses.index` | Sí |
| POST | `/admin-cursos` | `admin.courses.store` | Sí |
| PATCH | `/admin-cursos/estado/{course}` | `admin.courses.toggle-status` | Sí |
| PUT | `/admin-cursos/{course}` | `admin.courses.update` | Sí |
| DELETE | `/admin-cursos/{course}` | `admin.courses.destroy` | Sí |
| GET | `/admin-dashboard` | `admin.dashboard.index` | Sí |
| GET | `/admin-docentes-roles` | `admin.teacher-roles.index` | Sí |
| PATCH | `/admin-docentes-roles/estado/{teacherRole}` | `admin.teacher-roles.toggle-status` | Sí |
| POST | `/admin-docentes-roles/guardar` | `admin.teacher-roles.store` | Sí |
| PUT | `/admin-docentes-roles/{teacherRole}` | `admin.teacher-roles.update` | Sí |
| DELETE | `/admin-docentes-roles/{teacherRole}` | `admin.teacher-roles.destroy` | Sí |
| GET | `/admin-documentos` | `admin.documents.index` | Sí |
| GET | `/admin-documentos/crear` | `admin.documents.create` | Sí |
| GET | `/admin-documentos/editar/{managementDocument}` | `admin.documents.edit` | Sí |
| PUT | `/admin-documentos/editar/{managementDocument}` | `admin.documents.update` | Sí |
| PATCH | `/admin-documentos/estado/{managementDocument}` | `admin.documents.toggle-status` | Sí |
| POST | `/admin-documentos/guardar` | `admin.documents.store` | Sí |
| DELETE | `/admin-documentos/{managementDocument}` | `admin.documents.destroy` | Sí |
| GET | `/admin-empresa/editar` | `admin.enterprise.edit` | Sí |
| PUT | `/admin-empresa/{enterprise}` | `admin.enterprise.update` | Sí |
| GET | `/admin-enlaces` | `admin.links.index` | Sí |
| GET | `/admin-enlaces/crear` | `admin.links.create` | Sí |
| PATCH | `/admin-enlaces/estado/{link}` | `admin.links.toggle-status` | Sí |
| POST | `/admin-enlaces/guardar` | `admin.links.store` | Sí |
| PUT | `/admin-enlaces/{link}` | `admin.links.update` | Sí |
| DELETE | `/admin-enlaces/{link}` | `admin.links.destroy` | Sí |
| GET | `/admin-enlaces/{link}/editar` | `admin.links.edit` | Sí |
| GET | `/admin-estadisticas` | `admin.statistics.index` | Sí |
| GET | `/admin-estadisticas/crear` | `admin.statistics.create` | Sí |
| GET | `/admin-estadisticas/editar/{studentRecord}` | `admin.statistics.edit` | Sí |
| PUT | `/admin-estadisticas/editar/{studentRecord}` | `admin.statistics.update` | Sí |
| POST | `/admin-estadisticas/guardar` | `admin.statistics.store` | Sí |
| POST | `/admin-estadisticas/importar` | `admin.statistics.import` | Sí |
| GET | `/admin-estadisticas/ver/{studentRecord}` | `admin.statistics.show` | Sí |
| DELETE | `/admin-estadisticas/{studentRecord}` | `admin.statistics.destroy` | Sí |
| GET | `/admin-exams` | `admin.exams.index` | Sí |
| GET | `/admin-exams/crear-examen` | `admin.exams.create` | Sí |
| GET | `/admin-exams/editar-examen/{admission}` | `admin.exams.edit` | Sí |
| PUT | `/admin-exams/editar-examen/{admission}` | `admin.exams.update` | Sí |
| PATCH | `/admin-exams/estado/{admission}` | `admin.exams.toggle-status` | Sí |
| POST | `/admin-exams/guardar` | `admin.exams.store` | Sí |
| POST | `/admin-exams/imagen-admision` | `admin.exams.update-admission-image` | Sí |
| POST | `/admin-exams/imagen-cepre` | `admin.exams.update-cepre-image` | Sí |
| POST | `/admin-exams/importar` | `admin.exams.import` | Sí |
| GET | `/admin-exams/plantilla` | `admin.exams.template` | Sí |
| DELETE | `/admin-exams/{admission}` | `admin.exams.destroy` | Sí |
| GET | `/admin-firmas-certificados` | `admin.certificate-signatures.index` | Sí |
| POST | `/admin-firmas-certificados` | `admin.certificate-signatures.store` | Sí |
| PATCH | `/admin-firmas-certificados/estado/{certificateSignature}` | `admin.certificate-signatures.toggle-status` | Sí |
| PUT | `/admin-firmas-certificados/{certificateSignature}` | `admin.certificate-signatures.update` | Sí |
| DELETE | `/admin-firmas-certificados/{certificateSignature}` | `admin.certificate-signatures.destroy` | Sí |
| GET | `/admin-historia` | `admin.history.index` | Sí |
| GET | `/admin-historia/crear` | `admin.history.create` | Sí |
| GET | `/admin-historia/editar/{history}` | `admin.history.edit` | Sí |
| PUT | `/admin-historia/editar/{history}` | `admin.history.update` | Sí |
| PATCH | `/admin-historia/estado/{history}` | `admin.history.toggle-status` | Sí |
| POST | `/admin-historia/guardar` | `admin.history.store` | Sí |
| DELETE | `/admin-historia/{history}` | `admin.history.destroy` | Sí |
| GET | `/admin-inversiones` | `admin.account-balances.index` | Sí |
| DELETE | `/admin-inversiones/clean-table` | `admin.account-balances.clean-table` | Sí |
| POST | `/admin-inversiones/importar` | `admin.account-balances.import` | Sí |
| DELETE | `/admin-inversiones/limpiar-periodo` | `admin.account-balances.clear-period` | Sí |
| DELETE | `/admin-inversiones/limpiar-tabla` | `admin.account-balances.truncate` | Sí |
| DELETE | `/admin-inversiones/{accountBalance}` | `admin.account-balances.destroy` | Sí |
| GET | `/admin-itinerarios` | `admin.itineraries.index` | Sí |
| POST | `/admin-itinerarios` | `admin.itineraries.store` | Sí |
| PATCH | `/admin-itinerarios/estado/{itinerary}` | `admin.itineraries.toggle-status` | Sí |
| PUT | `/admin-itinerarios/{itinerary}` | `admin.itineraries.update` | Sí |
| DELETE | `/admin-itinerarios/{itinerary}` | `admin.itineraries.destroy` | Sí |
| GET | `/admin-licenciamiento` | `admin.licensing.index` | Sí |
| GET | `/admin-licenciamiento/crear` | `admin.licensing.create` | Sí |
| GET | `/admin-licenciamiento/editar/{licensing}` | `admin.licensing.edit` | Sí |
| PUT | `/admin-licenciamiento/editar/{licensing}` | `admin.licensing.update` | Sí |
| PATCH | `/admin-licenciamiento/estado/{licensing}` | `admin.licensing.toggle-status` | Sí |
| PATCH | `/admin-licenciamiento/etapa-actual/{licensing}` | `admin.licensing.set-current` | Sí |
| POST | `/admin-licenciamiento/guardar` | `admin.licensing.store` | Sí |
| DELETE | `/admin-licenciamiento/{licensing}` | `admin.licensing.destroy` | Sí |
| GET | `/admin-matriculas` | `admin.enrollments.index` | Sí |
| GET | `/admin-matriculas/crear` | `admin.enrollments.create` | Sí |
| GET | `/admin-matriculas/editar/{schedule}` | `admin.enrollments.edit` | Sí |
| PUT | `/admin-matriculas/editar/{schedule}` | `admin.enrollments.update` | Sí |
| PATCH | `/admin-matriculas/estado/{schedule}` | `admin.enrollments.toggle-status` | Sí |
| POST | `/admin-matriculas/guardar` | `admin.enrollments.store` | Sí |
| POST | `/admin-matriculas/importar` | `admin.enrollments.import` | Sí |
| GET | `/admin-matriculas/plantilla` | `admin.enrollments.template` | Sí |
| DELETE | `/admin-matriculas/{schedule}` | `admin.enrollments.destroy` | Sí |
| GET | `/admin-modulos` | `admin.modules.index` | Sí |
| POST | `/admin-modulos` | `admin.modules.store` | Sí |
| PATCH | `/admin-modulos/estado/{module}` | `admin.modules.toggle-status` | Sí |
| GET | `/admin-modulos/por-curso/{course}` | `admin.modules.by-course` | Sí |
| PUT | `/admin-modulos/{module}` | `admin.modules.update` | Sí |
| DELETE | `/admin-modulos/{module}` | `admin.modules.destroy` | Sí |
| GET | `/admin-perfil/{user?}` | `admin.profile.edit` | Sí |
| PUT | `/admin-perfil/{user?}` | `admin.profile.update` | Sí |
| PATCH | `/admin-perfil/{user?}` | `admin.profile.update.patch` | Sí |
| DELETE | `/admin-perfil/{user?}` | `admin.profile.destroy` | Sí |
| GET | `/admin-programas` | `admin.programs.index` | Sí |
| GET | `/admin-programas/campo-laboral/crear` | `admin.programs.job-fields.create` | Sí |
| GET | `/admin-programas/campo-laboral/editar/{jobField}` | `admin.programs.job-fields.edit` | Sí |
| PUT | `/admin-programas/campo-laboral/editar/{jobField}` | `admin.programs.job-fields.update` | Sí |
| PATCH | `/admin-programas/campo-laboral/estado/{jobField}` | `admin.programs.job-fields.toggle-status` | Sí |
| POST | `/admin-programas/campo-laboral/guardar` | `admin.programs.job-fields.store` | Sí |
| DELETE | `/admin-programas/campo-laboral/{jobField}` | `admin.programs.job-fields.destroy` | Sí |
| GET | `/admin-programas/competencias/crear` | `admin.programs.competencies.create` | Sí |
| GET | `/admin-programas/competencias/editar/{competency}` | `admin.programs.competencies.edit` | Sí |
| PUT | `/admin-programas/competencias/editar/{competency}` | `admin.programs.competencies.update` | Sí |
| PATCH | `/admin-programas/competencias/estado/{competency}` | `admin.programs.competencies.toggle-status` | Sí |
| POST | `/admin-programas/competencias/guardar` | `admin.programs.competencies.store` | Sí |
| DELETE | `/admin-programas/competencias/{competency}` | `admin.programs.competencies.destroy` | Sí |
| GET | `/admin-programas/crear-programa` | `admin.programs.create` | Sí |
| GET | `/admin-programas/editar-programa/{program}` | `admin.programs.edit` | Sí |
| PUT | `/admin-programas/editar-programa/{program}` | `admin.programs.update` | Sí |
| PATCH | `/admin-programas/estado/{program}` | `admin.programs.toggle-status` | Sí |
| POST | `/admin-programas/guardar` | `admin.programs.store` | Sí |
| GET | `/admin-programas/metadatos/crear` | `admin.programs.meta.create` | Sí |
| GET | `/admin-programas/metadatos/editar/{meta}` | `admin.programs.meta.edit` | Sí |
| PUT | `/admin-programas/metadatos/editar/{meta}` | `admin.programs.meta.update` | Sí |
| POST | `/admin-programas/metadatos/guardar` | `admin.programs.meta.store` | Sí |
| DELETE | `/admin-programas/metadatos/{meta}` | `admin.programs.meta.destroy` | Sí |
| GET | `/admin-programas/modulos/crear` | `admin.programs.modules.create` | Sí |
| GET | `/admin-programas/modulos/editar/{module}` | `admin.programs.modules.edit` | Sí |
| PUT | `/admin-programas/modulos/editar/{module}` | `admin.programs.modules.update` | Sí |
| PATCH | `/admin-programas/modulos/estado/{module}` | `admin.programs.modules.toggle-status` | Sí |
| POST | `/admin-programas/modulos/guardar` | `admin.programs.modules.store` | Sí |
| DELETE | `/admin-programas/modulos/{module}` | `admin.programs.modules.destroy` | Sí |
| GET | `/admin-programas/requisitos/crear` | `admin.programs.requirements.create` | Sí |
| GET | `/admin-programas/requisitos/editar/{requirement}` | `admin.programs.requirements.edit` | Sí |
| PUT | `/admin-programas/requisitos/editar/{requirement}` | `admin.programs.requirements.update` | Sí |
| PATCH | `/admin-programas/requisitos/estado/{requirement}` | `admin.programs.requirements.toggle-status` | Sí |
| POST | `/admin-programas/requisitos/guardar` | `admin.programs.requirements.store` | Sí |
| DELETE | `/admin-programas/requisitos/{requirement}` | `admin.programs.requirements.destroy` | Sí |
| DELETE | `/admin-programas/{program}` | `admin.programs.destroy` | Sí |
| DELETE | `/admin-programas/{program}/imagenes/{image}` | `admin.programs.images.destroy` | Sí |
| PATCH | `/admin-programas/{program}/imagenes/{image}/principal` | `admin.programs.images.set-main` | Sí |
| GET | `/admin-reclamos` | `admin.claims.index` | Sí |
| PATCH | `/admin-reclamos/estado/{claim}` | `admin.claims.status` | Sí |
| GET | `/admin-reclamos/{claim}` | `admin.claims.show` | Sí |
| GET | `/admin-reglamento-interno` | `admin.regulations.index` | Sí |
| GET | `/admin-reglamento-interno/descargar` | `admin.regulations.download` | Sí |
| GET | `/admin-roles` | `admin.roles.index` | Sí |
| GET | `/admin-roles/crear` | `admin.roles.create` | Sí |
| POST | `/admin-roles/guardar` | `admin.roles.store` | Sí |
| PUT | `/admin-roles/{role}` | `admin.roles.update` | Sí |
| DELETE | `/admin-roles/{role}` | `admin.roles.destroy` | Sí |
| GET | `/admin-roles/{role}/editar` | `admin.roles.edit` | Sí |
| GET | `/admin-scholarships` | `admin.scholarships.index` | Sí |
| GET | `/admin-scholarships/beneficiarios/descargar/{beneficiary}` | `admin.scholarships.beneficiaries.download` | Sí |
| GET | `/admin-scholarships/beneficiarios/editar/{beneficiary}` | `admin.scholarships.beneficiaries.edit` | Sí |
| PUT | `/admin-scholarships/beneficiarios/editar/{beneficiary}` | `admin.scholarships.beneficiaries.update` | Sí |
| PATCH | `/admin-scholarships/beneficiarios/estado/{beneficiary}` | `admin.scholarships.beneficiaries.toggle-status` | Sí |
| POST | `/admin-scholarships/beneficiarios/guardar` | `admin.scholarships.beneficiaries.store` | Sí |
| DELETE | `/admin-scholarships/beneficiarios/{beneficiary}` | `admin.scholarships.beneficiaries.destroy` | Sí |
| GET | `/admin-scholarships/crear-beca` | `admin.scholarships.create` | Sí |
| GET | `/admin-scholarships/editar-beca/{scholarship}` | `admin.scholarships.edit` | Sí |
| PUT | `/admin-scholarships/editar-beca/{scholarship}` | `admin.scholarships.update` | Sí |
| PATCH | `/admin-scholarships/estado/{scholarship}` | `admin.scholarships.toggle-status` | Sí |
| POST | `/admin-scholarships/guardar` | `admin.scholarships.store` | Sí |
| DELETE | `/admin-scholarships/{scholarship}` | `admin.scholarships.destroy` | Sí |
| GET | `/admin-socios` | `admin.partners.index` | Sí |
| GET | `/admin-socios/crear` | `admin.partners.create` | Sí |
| PATCH | `/admin-socios/estado/{partner}` | `admin.partners.toggle-status` | Sí |
| POST | `/admin-socios/guardar` | `admin.partners.store` | Sí |
| PUT | `/admin-socios/{partner}` | `admin.partners.update` | Sí |
| DELETE | `/admin-socios/{partner}` | `admin.partners.destroy` | Sí |
| GET | `/admin-socios/{partner}/editar` | `admin.partners.edit` | Sí |
| GET | `/admin-solicitudes-vacantes` | `admin.job-submissions.index` | Sí |
| POST | `/admin-solicitudes-vacantes` | `admin.job-submissions.store` | Sí |
| PUT | `/admin-solicitudes-vacantes/{submission}` | `admin.job-submissions.update` | Sí |
| DELETE | `/admin-solicitudes-vacantes/{submission}` | `admin.job-submissions.destroy` | Sí |
| PATCH | `/admin-solicitudes-vacantes/{submission}/aprobar` | `admin.job-submissions.approve` | Sí |
| PATCH | `/admin-solicitudes-vacantes/{submission}/rechazar` | `admin.job-submissions.reject` | Sí |
| GET | `/admin-titulos` | `admin.degree-records.index` | Sí |
| GET | `/admin-titulos/crear` | `admin.degree-records.create` | Sí |
| GET | `/admin-titulos/editar/{degreeRecord}` | `admin.degree-records.edit` | Sí |
| PUT | `/admin-titulos/editar/{degreeRecord}` | `admin.degree-records.update` | Sí |
| POST | `/admin-titulos/guardar` | `admin.degree-records.store` | Sí |
| POST | `/admin-titulos/importar` | `admin.degree-records.import` | Sí |
| GET | `/admin-titulos/ver/{degreeRecord}` | `admin.degree-records.show` | Sí |
| DELETE | `/admin-titulos/{degreeRecord}` | `admin.degree-records.destroy` | Sí |
| GET | `/admin-trabajos` | `admin.works.index` | Sí |
| POST | `/admin-trabajos/buscar-automatico` | `admin.works.fetch-jobs` | Sí |
| GET | `/admin-trabajos/convocatorias-internas` | `admin.works.internal-calls` | Sí |
| GET | `/admin-trabajos/crear-oferta` | `admin.works.create` | Sí |
| POST | `/admin-trabajos/eliminar-masivo` | `admin.works.bulk-delete` | Sí |
| PATCH | `/admin-trabajos/estado/{offer}` | `admin.works.toggle-status` | Sí |
| POST | `/admin-trabajos/guardar` | `admin.works.store` | Sí |
| DELETE | `/admin-trabajos/vaciar-tabla` | `admin.works.clear-all` | Sí |
| PUT | `/admin-trabajos/{offer}` | `admin.works.update` | Sí |
| DELETE | `/admin-trabajos/{offer}` | `admin.works.destroy` | Sí |
| GET | `/admin-trabajos/{offer}/editar-oferta` | `admin.works.edit` | Sí |
| GET | `/admin-tupa` | `admin.tupa.index` | Sí |
| GET | `/admin-tupa/categorias/crear` | `admin.tupa.categories.create` | Sí |
| GET | `/admin-tupa/categorias/editar/{category}` | `admin.tupa.categories.edit` | Sí |
| PUT | `/admin-tupa/categorias/editar/{category}` | `admin.tupa.categories.update` | Sí |
| PATCH | `/admin-tupa/categorias/estado/{category}` | `admin.tupa.categories.toggle-status` | Sí |
| POST | `/admin-tupa/categorias/guardar` | `admin.tupa.categories.store` | Sí |
| DELETE | `/admin-tupa/categorias/{category}` | `admin.tupa.categories.destroy` | Sí |
| GET | `/admin-tupa/crear-tupa` | `admin.tupa.create` | Sí |
| GET | `/admin-tupa/editar-tupa/{tupa}` | `admin.tupa.edit` | Sí |
| PUT | `/admin-tupa/editar-tupa/{tupa}` | `admin.tupa.update` | Sí |
| PATCH | `/admin-tupa/estado/{tupa}` | `admin.tupa.toggle-status` | Sí |
| POST | `/admin-tupa/guardar` | `admin.tupa.store` | Sí |
| GET | `/admin-tupa/procedimientos/crear` | `admin.tupa.procedures.create` | Sí |
| GET | `/admin-tupa/procedimientos/editar/{procedure}` | `admin.tupa.procedures.edit` | Sí |
| PUT | `/admin-tupa/procedimientos/editar/{procedure}` | `admin.tupa.procedures.update` | Sí |
| PATCH | `/admin-tupa/procedimientos/estado/{procedure}` | `admin.tupa.procedures.toggle-status` | Sí |
| POST | `/admin-tupa/procedimientos/guardar` | `admin.tupa.procedures.store` | Sí |
| DELETE | `/admin-tupa/procedimientos/{procedure}` | `admin.tupa.procedures.destroy` | Sí |
| DELETE | `/admin-tupa/{tupa}` | `admin.tupa.destroy` | Sí |
| GET | `/admin-usuarios` | `admin.users.index` | Sí |
| POST | `/admin-usuarios` | `admin.users.store` | Sí |
| GET, POST | `/admin-usuarios/consultar-dni/{dni?}` | `admin.users.search-dni` | Sí |
| POST | `/admin-usuarios/conteo-masivo` | `admin.users.count-bulk-delete` | Sí |
| GET | `/admin-usuarios/crear` | `admin.users.create` | Sí |
| POST, DELETE | `/admin-usuarios/eliminar-masivo` | `admin.users.bulk-delete` | Sí |
| PATCH | `/admin-usuarios/estado/{user}` | `admin.users.toggle-status` | Sí |
| POST | `/admin-usuarios/importar` | `admin.users.import` | Sí |
| GET | `/admin-usuarios/plantilla` | `admin.users.template` | Sí |
| GET, POST | `/admin-usuarios/search-dni/{dni?}` | `admin.users.search-dni.alias-usuarios` | Sí |
| PUT | `/admin-usuarios/{user}` | `admin.users.update` | Sí |
| DELETE | `/admin-usuarios/{user}` | `admin.users.destroy` | Sí |
| GET | `/admin-usuarios/{user}/editar` | `admin.users.edit` | Sí |
| PATCH, POST | `/admin-usuarios/{user}/password` | `admin.users.password.update` | Sí |
| GET | `/admin-usuarios/{user}/password` | `admin.users.password.show` | Sí |
| Varios | `/admin/certificate-signatures/index` | — | Sí |
| Varios | `/admin/dashboard` | — | Sí |
| GET, POST | `/admin/users/search-dni/{dni?}` | `admin.users.search-dni.alias` | Sí |
| PATCH, POST | `/admin/usuarios/{user}/password` | `admin.users.password.alias` | Sí |
| GET | `/admin/usuarios/{user}/password` | `admin.users.password.alias.get` | Sí |
