# Especificación del módulo Bolsa de Trabajo

**Sistema:** portal del IESTP Francisco Vigo Caballero
**Alcance:** solo el módulo Bolsa de Trabajo
**Base:** código del repositorio al 29 de diciembre de 2026 (commit `9174bf2`, más las correcciones de permisos, privacidad y vaciado de esa fecha)
**Documento relacionado:** `MANUAL_BOLSA_DE_TRABAJO.docx`, para las personas que usan el módulo

## Contenido

1. [Resumen](#1-resumen)
2. [Actores y permisos](#2-actores-y-permisos)
3. [Arquitectura](#3-arquitectura)
4. [Requisitos funcionales](#4-requisitos-funcionales)
5. [Reglas de negocio](#5-reglas-de-negocio)
6. [Casos de uso](#6-casos-de-uso)
7. [Diagramas de proceso](#7-diagramas-de-proceso)
8. [Modelo de datos](#8-modelo-de-datos)
9. [Validaciones](#9-validaciones)
10. [Rutas](#10-rutas)
11. [Integraciones externas](#11-integraciones-externas)
12. [Requisitos no funcionales](#12-requisitos-no-funcionales)
13. [Pruebas](#13-pruebas)
14. [Problemas conocidos y mejoras](#14-problemas-conocidos-y-mejoras)

---

## 1. Resumen

El módulo conecta a estudiantes y egresados con empresas. Tiene tres submódulos en el panel y una página pública.

| Submódulo | Ubicación | Función |
| :--- | :--- | :--- |
| Ofertas Laborales | `/admin-trabajos` | Administra las ofertas que se publican, propias o traídas de portales de empleo. |
| Solicitudes de Vacantes | `/admin-solicitudes-vacantes` | Revisa las vacantes que envían las empresas y las publica al aprobarlas. |
| Casos de Éxito | `/admin-casos-exito` | Administra historias de estudiantes y egresados. |
| Portal público | `/servicios/bolsa-de-trabajo` | Muestra ofertas, directorio de egresados y estudiantes, y casos de éxito. Recibe vacantes de empresas. |

**Fuera del alcance actual:** el sistema no registra postulaciones, no gestiona cuentas de empresa y no envía avisos por correo. La postulación ocurre en el enlace o correo de cada oferta.

---

## 2. Actores y permisos

| Actor | Sesión | Qué hace |
| :--- | :---: | :--- |
| Visitante o postulante | No | Consulta ofertas, perfiles e historias; postula fuera del sistema. |
| Empresa | No | Envía vacantes con el formulario público. |
| Estudiante o egresado | Sí, para su perfil | Mantiene los datos y el CV que aparecen en el directorio. |
| Gestor de empleabilidad | Sí | Administra los tres submódulos. |
| Computrabajo y Bumeran | — | Portales que consulta la búsqueda automática. |

### 2.1. Permiso `gestionar-trabajos`

`RoleSeeder` lo asigna a los roles **Director**, **Administrador**, **Admin** y **Coordinador de Empleabilidad**.

`JobVacancySubmission::userCanManage()` autoriza a quien cumpla cualquiera de estas condiciones:

1. Tiene el permiso `gestionar-trabajos`.
2. Tiene uno de esos cuatro roles.
3. Su campo `users.role` contiene uno de esos nombres, sin distinguir mayúsculas.

### 2.2. Control de acceso que se aplica hoy

| Submódulo | Exige sesión | Exige permiso |
| :--- | :---: | :---: |
| Solicitudes de Vacantes | Sí | Sí |
| Ofertas Laborales | Sí | Sí |
| Casos de Éxito | Sí | Sí |

Ofertas y Casos de Éxito usan el middleware `can:administrar-bolsa-trabajo`, un *gate* definido en `AppServiceProvider` que llama a `userCanManage()`. Solicitudes llama a ese mismo método desde su controlador. Sin autorización, los tres responden 403.

El menú y los accesos del resumen general solo se muestran a quien tiene autorización (`auth.user.can_manage_job_board`).

---

## 3. Arquitectura

Laravel 11 sirve las páginas con Inertia y Vue 3. La base de datos es MySQL o MariaDB.

```mermaid
flowchart LR
    subgraph Navegador
        JB["Services/JobBoard.vue"]
        SS["SuccessStories/Show.vue"]
        AJ["Admin/Jobs"]
        AS["Admin/JobSubmissions"]
        AE["Admin/SuccessStories"]
    end
    subgraph Servidor["Servidor Laravel"]
        APP["AppController"]
        JC["JobsController"]
        VC["JobVacancySubmissionController"]
        SC["SuccessStoryController"]
        HS["HtmlSanitizer"]
    end
    subgraph Datos
        DB[("MySQL")]
        FS[("Disco public")]
    end
    EXT["Computrabajo y Bumeran"]

    JB --> APP
    SS --> APP
    JB -->|"envía vacante"| VC
    AJ --> JC
    AS --> VC
    AE --> SC
    SC --> HS
    APP --> DB
    JC --> DB
    VC --> DB
    SC --> DB
    SC --> FS
    JC -->|"HTTP"| EXT
```

| Capa | Archivos |
| :--- | :--- |
| Controladores | `JobsController`, `JobVacancySubmissionController`, `SuccessStoryController`, `AppController` (`offers`, `successStoryDetail`) |
| Validación | `JobValidate`, `JobVacancySubmissionRequest`, `JobVacancySubmissionReviewRequest`, `SuccessStoryRequest` |
| Modelos | `JobOffer`, `JobVacancySubmission`, `SuccessStory`, `Image`, `StudyProgram`, `User` |
| Páginas | `Admin/Jobs/{Index,Create,Edit}`, `Admin/JobSubmissions/Index`, `Admin/SuccessStories/{Index,Create,Edit}`, `Services/JobBoard`, `SuccessStories/Show` |
| Componentes | `BlogGalleryUpload`, `PhotoGalleryViewer`, `RichTextEditor` |

El resumen general (`/admin-dashboard`) también muestra el total de ofertas, las vigentes y las recientes.

---

## 4. Requisitos funcionales

### 4.1. Ofertas Laborales

| Código | Requisito |
| :--- | :--- |
| RF-01 | Listar las ofertas de 10 en 10, de la más reciente a la más antigua, con totales de activas, inactivas e internas. |
| RF-02 | Buscar por título, empresa, ubicación o descripción, y filtrar por estado y fuente. |
| RF-03 | Crear y editar ofertas. |
| RF-04 | Activar o desactivar una oferta desde el listado. |
| RF-05 | Eliminar una oferta, varias seleccionadas o todas. |
| RF-06 | Buscar ofertas en Computrabajo Perú y Bumeran Perú a pedido del gestor. |

### 4.2. Solicitudes de Vacantes

| Código | Requisito |
| :--- | :--- |
| RF-07 | Recibir vacantes de empresas sin exigir una cuenta. |
| RF-08 | Listar las solicitudes de 10 en 10, primero las pendientes, luego las aprobadas y al final las rechazadas. |
| RF-09 | Buscar por puesto, empresa, RUC, contacto, correo o ubicación, y filtrar por estado y programa. |
| RF-10 | Registrar y editar solicitudes desde el panel. |
| RF-11 | Aprobar una solicitud y publicar su oferta. |
| RF-12 | Rechazar una solicitud y desactivar su oferta, si existe. |
| RF-13 | Guardar quién revisó, cuándo y con qué observaciones. |
| RF-14 | Eliminar solicitudes. |

### 4.3. Casos de Éxito

| Código | Requisito |
| :--- | :--- |
| RF-15 | Crear y editar historias con texto enriquecido, cita, detalles y galería de fotos. |
| RF-16 | Elegir la foto principal de la galería. |
| RF-17 | Publicar una historia, dejarla en borrador o destacarla. |
| RF-18 | Buscar y filtrar por carrera y estado. |
| RF-19 | Eliminar una historia junto con sus fotos. |

### 4.4. Portal público

| Código | Requisito |
| :--- | :--- |
| RF-20 | Mostrar las ofertas activas de 9 en 9, con búsqueda y filtros por ubicación y fuente. |
| RF-21 | Abrir el detalle de una oferta y llevar al enlace de postulación. |
| RF-22 | Mostrar el directorio de estudiantes, egresados y titulados activos, con sus datos de contacto y CV. |
| RF-23 | Mostrar los casos publicados, primero los destacados, con página propia para cada uno. |
| RF-24 | Abrir una pestaña concreta con `?tab=ofertas`, `?tab=estudiantes` o `?tab=casos-exito`. |

---

## 5. Reglas de negocio

| Código | Regla |
| :--- | :--- |
| RN-01 | Solo las ofertas con `is_active = true` aparecen en el portal. |
| RN-02 | Una oferta sin enlace se guarda con `#`, y sin fuente, con `Bolsa Institucional`. |
| RN-03 | Una oferta cuenta como interna si su fuente contiene el texto `Interna`. |
| RN-04 | Toda solicitud nueva queda `pendiente`, venga del portal o del panel. |
| RN-05 | Al aprobar, se crea una oferta activa con la fuente `Empresa Aliada FVC`. Si la solicitud ya tenía oferta, se actualiza y se reactiva. |
| RN-06 | Al rechazar, la oferta vinculada queda inactiva; no se borra. |
| RN-07 | Al editar una solicitud aprobada, su oferta se sobrescribe con los datos de la solicitud. |
| RN-08 | Al eliminar una solicitud, su oferta **no** se elimina ni se desactiva. |
| RN-09 | La descripción publicada incluye modalidad, contrato, remuneración, programa, fecha límite y el **nombre, correo y teléfono** del contacto. |
| RN-10 | Sin enlace de postulación, la oferta usa `mailto:` con el correo del contacto. |
| RN-11 | La fecha límite es informativa: ninguna oferta se desactiva sola al vencer. |
| RN-12 | En el portal, la fecha límite no puede ser anterior a hoy. En el panel no hay esa restricción. |
| RN-13 | La búsqueda automática reconoce una oferta repetida por su URL. |
| RN-14 | Al actualizar una oferta repetida se sobrescriben título, empresa, ubicación, descripción y fuente. El estado activo o inactivo se conserva. |
| RN-15 | El `slug` de un caso se genera del título y es único. Cambia si cambia el título, por lo que el enlace anterior deja de funcionar. |
| RN-16 | Un caso en borrador responde 404 en su página pública. |
| RN-17 | Si la galería queda sin foto principal, se toma la primera. |
| RN-18 | El directorio público solo entrega nombre, rol, cargo, carrera, teléfono, foto, CV y correo. El correo se omite si contiene el DNI, como ocurre con `estudiante_<DNI>@…`. |
| RN-19 | Al vaciar las ofertas, las solicitudes vinculadas quedan sin oferta y los identificadores no se reutilizan. |
| RN-20 | Aparecen en el directorio los usuarios activos con rol `Estudiante`, `Egresado` o `Titulado`, o con correo que empieza por `estudiante_`. No hay opción para excluirse. |

---

## 6. Casos de uso

```mermaid
flowchart LR
    V(["Visitante o postulante"])
    E(["Empresa"])
    A(["Estudiante o egresado"])
    G(["Gestor de empleabilidad"])
    X(["Portales de empleo"])

    subgraph M["Bolsa de Trabajo"]
        CU1["CU-01 Consultar ofertas y postular"]
        CU2["CU-02 Enviar una vacante"]
        CU3["CU-03 Revisar una solicitud"]
        CU4["CU-04 Administrar ofertas"]
        CU5["CU-05 Buscar ofertas en portales"]
        CU6["CU-06 Administrar casos de éxito"]
        CU7["CU-07 Consultar el directorio"]
        CU8["CU-08 Mantener el perfil y el CV"]
        CU9["CU-09 Leer casos de éxito"]
    end

    V --- CU1
    V --- CU9
    E --- CU2
    E --- CU7
    A --- CU8
    G --- CU3
    G --- CU4
    G --- CU5
    G --- CU6
    CU5 --- X
```

### CU-01. Consultar ofertas y postular

| | |
| :--- | :--- |
| **Actor** | Visitante o postulante |
| **Precondición** | Existe al menos una oferta activa. |
| **Flujo principal** | 1. Abre la Bolsa de Trabajo. 2. Busca o filtra. 3. Pulsa **Ver Detalles**. 4. Pulsa **Postular**. 5. El sistema abre el portal externo o el correo del contacto. |
| **Alternativas** | Sin resultados: se ofrece **Restablecer Filtros**. Oferta sin enlace: el botón aparece, pero no lleva a ningún formulario ([P-07](#14-problemas-conocidos-y-mejoras)). |
| **Resultado** | La postulación continúa fuera del sistema y no queda registrada. |

### CU-02. Enviar una vacante

| | |
| :--- | :--- |
| **Actor** | Empresa |
| **Flujo principal** | 1. Pulsa **Promociona tu oferta laboral con nosotros**. 2. Completa el formulario. 3. Pulsa **Enviar Oferta Laboral**. 4. El sistema valida y guarda la solicitud como pendiente. 5. Muestra la confirmación. |
| **Alternativas** | Datos inválidos: se muestran los errores junto a cada campo y no se guarda nada. |
| **Resultado** | Solicitud `pendiente`, visible en el panel. |

### CU-03. Revisar una solicitud

| | |
| :--- | :--- |
| **Actor** | Gestor de empleabilidad |
| **Precondición** | Tiene autorización según la sección 2.1. |
| **Flujo principal** | 1. Abre el detalle. 2. Verifica los datos. 3. Pulsa **Aprobar y Publicar**. 4. Escribe observaciones, si hace falta. 5. Confirma. 6. El sistema publica la oferta y registra la revisión en una sola transacción. |
| **Alternativas** | Rechazo: la solicitud queda `rechazado` y su oferta, si existe, inactiva. Datos por corregir: edita la solicitud antes de aprobar. Sin autorización: error 403. |
| **Resultado** | Solicitud revisada, con responsable, fecha y observaciones. |

### CU-04. Administrar ofertas

| | |
| :--- | :--- |
| **Actor** | Gestor de empleabilidad |
| **Flujo principal** | 1. Pulsa **Nueva Oferta**. 2. Completa los datos. 3. Decide si se publica de inmediato. 4. Guarda. |
| **Alternativas** | Editar, activar o desactivar, eliminar una, eliminar varias o vaciar la tabla. Toda eliminación pide confirmación y es definitiva. |
| **Resultado** | El portal refleja el cambio de inmediato. |

### CU-05. Buscar ofertas en portales

| | |
| :--- | :--- |
| **Actor** | Gestor de empleabilidad |
| **Flujo principal** | 1. Pulsa **Buscar Automáticamente**. 2. Pulsa **Iniciar Búsqueda Ahora**. 3. El sistema consulta los dos portales. 4. Guarda las ofertas nuevas como activas y actualiza las repetidas. 5. Muestra el resumen. |
| **Alternativas** | Un portal no responde: se omite esa consulta y continúa. Se agota el tiempo: se muestra un aviso y se conservan las ofertas ya guardadas. |
| **Resultado** | Ofertas nuevas **ya publicadas**, sin revisión previa. |

### CU-06. Administrar casos de éxito

| | |
| :--- | :--- |
| **Actor** | Gestor de empleabilidad |
| **Flujo principal** | 1. Pulsa **Nuevo Caso de Éxito**. 2. Completa título, nombre y relato. 3. Agrega fotos y elige la principal. 4. Decide si se destaca y si se publica. 5. Guarda. |
| **Alternativas** | Relato vacío o foto no admitida: se muestra el error. |
| **Resultado** | Historia publicada o en borrador. |

### CU-07. Consultar el directorio

| | |
| :--- | :--- |
| **Actor** | Empresa o visitante |
| **Flujo principal** | 1. Abre **Perfiles de Egresados y Estudiantes**. 2. Busca o filtra por carrera. 3. Pulsa **Ver Perfil**. 4. Contacta a la persona o descarga su CV. |
| **Resultado** | El contacto ocurre fuera del sistema. |

### CU-08. Mantener el perfil y el CV

| | |
| :--- | :--- |
| **Actor** | Estudiante o egresado |
| **Flujo principal** | 1. Inicia sesión. 2. Abre **Actualizar Datos** (`/admin-perfil`). 3. Actualiza sus datos y sube el CV en PDF, hasta 5 MB. 4. Guarda. |
| **Resultado** | El directorio muestra los datos nuevos. |

### CU-09. Leer casos de éxito

| | |
| :--- | :--- |
| **Actor** | Visitante |
| **Flujo principal** | 1. Abre la pestaña **Casos de Éxito**. 2. Busca o filtra por carrera. 3. Abre una historia. 4. Copia el enlace o sigue con una de las tres historias relacionadas. |

---

## 7. Diagramas de proceso

### 7.1. Estados de una solicitud

```mermaid
stateDiagram-v2
    [*] --> Pendiente: se recibe o se registra
    Pendiente --> Aprobada: aprobar
    Pendiente --> Rechazada: rechazar
    Aprobada --> Rechazada: rechazar
    Rechazada --> Aprobada: aprobar
    note right of Aprobada
        Oferta creada o reactivada
    end note
    note left of Rechazada
        Oferta inactiva, si existe
    end note
```

La edición no cambia el estado. La solicitud puede eliminarse desde cualquiera de los tres.

### 7.2. Envío y aprobación de una vacante

```mermaid
sequenceDiagram
    actor E as Empresa
    participant P as Portal
    participant C as JobVacancySubmissionController
    participant B as Base de datos
    actor G as Gestor

    E->>P: Completa el formulario
    P->>C: POST /servicios/bolsa-de-trabajo/solicitudes
    alt Datos inválidos
        C-->>P: Errores por campo
    else Datos válidos
        C->>B: Guarda la solicitud como pendiente
        C-->>P: Confirmación
    end
    G->>C: PATCH .../aprobar con observaciones
    C->>C: Comprueba la autorización
    rect rgb(235, 242, 255)
        Note over C,B: Una sola transacción
        alt Ya tenía oferta
            C->>B: Actualiza y reactiva la oferta
        else Sin oferta
            C->>B: Crea la oferta activa
        end
        C->>B: Marca aprobada y guarda revisor y fecha
    end
    C-->>G: Vacante publicada
```

### 7.3. Búsqueda automática

```mermaid
flowchart TD
    A["El gestor inicia la búsqueda"] --> B["Tomar un término de una carrera"]
    B --> C["Consultar Computrabajo y luego Bumeran"]
    C --> D{"¿Hay datos JSON-LD?"}
    D -->|Sí| E["Leer las ofertas estructuradas"]
    D -->|No| F["Leer las tarjetas HTML"]
    E --> G{"¿Menciona otro país?"}
    F --> G
    G -->|Sí| H["Descartar"]
    G -->|No| I{"¿La URL ya existe?"}
    I -->|Sí| J["Actualizar sin cambiar el estado"]
    I -->|No| K["Crear como activa"]
    H --> L{"¿Quedan términos?"}
    J --> L
    K --> L
    L -->|"Sí, tras 0,6 s"| B
    L -->|No| M["Mostrar el resumen"]
```

### 7.4. Visibilidad de un caso de éxito

```mermaid
stateDiagram-v2
    [*] --> Borrador: guardar sin publicar
    [*] --> Publicado: guardar y publicar
    Borrador --> Publicado: cambiar estado
    Publicado --> Borrador: cambiar estado
```

---

## 8. Modelo de datos

```mermaid
erDiagram
    JOB_OFFERS |o--o{ JOB_VACANCY_SUBMISSIONS : "publica"
    STUDY_PROGRAMS |o--o{ JOB_VACANCY_SUBMISSIONS : "afín a"
    USERS |o--o{ JOB_VACANCY_SUBMISSIONS : "revisa"
    STUDY_PROGRAMS |o--o{ SUCCESS_STORIES : "formó a"
    SUCCESS_STORIES ||--o{ IMAGES : "tiene"

    JOB_OFFERS {
        bigint id PK
        string title
        string company
        string location
        text description
        string url
        string source
        boolean is_active
    }
    JOB_VACANCY_SUBMISSIONS {
        bigint id PK
        string title
        string company
        string company_ruc
        string contact_name
        string contact_email
        bigint study_program_id FK
        date application_deadline
        string status
        text review_notes
        bigint reviewed_by FK
        timestamp reviewed_at
        bigint job_offer_id FK
    }
    SUCCESS_STORIES {
        bigint id PK
        string title
        string slug UK
        string student_name
        bigint study_program_id FK
        longtext content
        boolean is_featured
        boolean is_published
    }
    IMAGES {
        bigint id PK
        string path
        boolean is_main
        string imageable_type
        bigint imageable_id
    }
```

Todas las tablas del módulo incluyen `created_at` y `updated_at`. Las claves foráneas quedan en nulo si se borra el registro relacionado.

### 8.1. `job_offers`

| Columna | Tipo | Nulo | Nota |
| :--- | :--- | :---: | :--- |
| `title`, `company` | varchar(255) | No | |
| `location` | varchar(255) | Sí | |
| `description` | text | Sí | |
| `url` | varchar(255) | No | Sin índice único. |
| `source` | varchar(255) | No | |
| `is_active` | boolean | No | Por defecto, activa. |

### 8.2. `job_vacancy_submissions`

| Columna | Tipo | Nulo | Nota |
| :--- | :--- | :---: | :--- |
| `title`, `company`, `location` | varchar(255) | No | |
| `company_ruc` | varchar(20) | Sí | |
| `contact_name`, `contact_email` | varchar(180) | No | |
| `contact_phone` | varchar(30) | Sí | |
| `study_program_id` | FK | Sí | `study_programs` |
| `modality` | varchar(50) | No | Por defecto, `Presencial`. |
| `contract_type` | varchar(80) | Sí | |
| `salary_range` | varchar(120) | Sí | Texto libre. |
| `application_deadline` | date | Sí | |
| `application_url` | varchar(500) | Sí | |
| `description` | text | No | |
| `status` | varchar(30) | No | `pendiente`, `aprobado` o `rechazado`. Con índice. |
| `review_notes` | text | Sí | |
| `reviewed_by` | FK | Sí | `users` |
| `reviewed_at` | timestamp | Sí | |
| `job_offer_id` | FK | Sí | `job_offers` |

### 8.3. `success_stories`

| Columna | Tipo | Nulo | Nota |
| :--- | :--- | :---: | :--- |
| `title`, `student_name` | varchar(255) | No | |
| `slug` | varchar(255) | No | Único. |
| `study_program_id` | FK | Sí | `study_programs` |
| `graduation_year` | varchar(20) | Sí | |
| `current_position`, `company` | varchar(255) | Sí | |
| `quote` | text | Sí | |
| `content` | longtext | No | HTML saneado. |
| `details` | longtext | Sí | HTML saneado. |
| `is_featured` | boolean | No | Por defecto, no. |
| `is_published` | boolean | No | Por defecto, sí. |

Las fotos usan la tabla polimórfica `images` y se guardan en `storage/app/public/success-stories`.

---

## 9. Validaciones

| Formulario | Obligatorios | Reglas adicionales |
| :--- | :--- | :--- |
| Oferta | Título, empresa, ubicación, descripción | URL válida de hasta 500 caracteres. Fuente de hasta 100. |
| Solicitud | Título, empresa, contacto, correo, ubicación, modalidad, descripción | RUC de 11 dígitos. Modalidad y contrato dentro de las opciones. URL de hasta 500 caracteres. |
| Revisión | Ninguno | Observaciones de hasta 2000 caracteres. |
| Caso de éxito | Título, nombre, relato | Cita de hasta 1000 caracteres. Hasta 20 fotos por envío, de 10 MB cada una, en JPG, PNG, WEBP, GIF o AVIF. |

**Modalidades:** Presencial, Semipresencial, Remoto.
**Contratos:** Tiempo Completo, Medio Tiempo, Prácticas Preprofesionales, Prácticas Profesionales, Por Locación / Proyecto.

---

## 10. Rutas

### 10.1. Públicas

| Método | Ruta | Nombre |
| :--- | :--- | :--- |
| GET | `/servicios/bolsa-de-trabajo` | `bolsa-de-trabajo` |
| POST | `/servicios/bolsa-de-trabajo/solicitudes` | `job-submissions.store` |
| GET | `/casos-de-exito/{slug}` | `success-stories.show` |

### 10.2. Ofertas (`admin.works.*`)

| Método | Ruta | Acción |
| :--- | :--- | :--- |
| GET | `/admin-trabajos` | Listar |
| GET | `/admin-trabajos/convocatorias-internas` | Listar las internas; ningún enlace del panel lleva aquí |
| GET | `/admin-trabajos/crear-oferta` | Formulario de alta |
| POST | `/admin-trabajos/guardar` | Crear |
| GET | `/admin-trabajos/{offer}/editar-oferta` | Formulario de edición |
| PUT | `/admin-trabajos/{offer}` | Actualizar |
| PATCH | `/admin-trabajos/estado/{offer}` | Activar o desactivar |
| DELETE | `/admin-trabajos/{offer}` | Eliminar |
| POST | `/admin-trabajos/eliminar-masivo` | Eliminar por `ids`, o por filtros con `select_all` |
| DELETE | `/admin-trabajos/vaciar-tabla` | Eliminar todas |
| POST | `/admin-trabajos/buscar-automatico` | Búsqueda en portales; responde JSON |

`select_all` solo existe en el servidor; la pantalla envía siempre `ids`. Sin filtros, `select_all` elimina todas las ofertas.

### 10.3. Solicitudes (`admin.job-submissions.*`)

| Método | Ruta | Acción |
| :--- | :--- | :--- |
| GET | `/admin-solicitudes-vacantes` | Listar |
| POST | `/admin-solicitudes-vacantes` | Registrar |
| PUT | `/admin-solicitudes-vacantes/{submission}` | Actualizar |
| PATCH | `/admin-solicitudes-vacantes/{submission}/aprobar` | Aprobar |
| PATCH | `/admin-solicitudes-vacantes/{submission}/rechazar` | Rechazar |
| DELETE | `/admin-solicitudes-vacantes/{submission}` | Eliminar |

### 10.4. Casos de éxito (`admin.success-stories.*`)

| Método | Ruta | Acción |
| :--- | :--- | :--- |
| GET | `/admin-casos-exito` | Listar |
| GET | `/admin-casos-exito/crear` | Formulario de alta |
| POST | `/admin-casos-exito/guardar` | Crear |
| GET | `/admin-casos-exito/{successStory}/editar` | Formulario de edición |
| PUT | `/admin-casos-exito/{successStory}` | Actualizar |
| PATCH | `/admin-casos-exito/estado/{successStory}` | Publicar o pasar a borrador |
| DELETE | `/admin-casos-exito/{successStory}` | Eliminar con sus fotos |

---

## 11. Integraciones externas

| Aspecto | Detalle |
| :--- | :--- |
| Portales | `computrabajo.com.pe` y `bumeran.com.pe` |
| Consultas | 18 términos repartidos en las cinco carreras; 36 peticiones por búsqueda |
| Pausa | 0,6 s entre términos |
| Tiempo máximo | 15 s por petición; 120 s de ejecución en PHP; 130 s de espera en el navegador |
| Lectura | Primero datos `JobPosting` en JSON-LD; si no hay, tarjetas HTML |
| Exclusión | Ofertas cuyo título o ubicación mencione otro país de la lista |
| Programación | Ninguna; siempre la inicia el gestor |

La lectura depende de la estructura de cada portal: si esta cambia, la búsqueda puede devolver cero resultados sin mostrar un error. Conviene comprobar también que las condiciones de uso de cada portal permitan esta consulta.

El comando `php artisan scrape:jobs {source_url} {source_name}` es una plantilla: sus selectores y su dominio son de ejemplo, y no sirve para los portales reales sin adaptarlo.

---

## 12. Requisitos no funcionales

| Aspecto | Situación actual |
| :--- | :--- |
| Seguridad | Protección CSRF y consultas parametrizadas. El relato y los detalles de los casos se sanean antes de guardarse. Los tres submódulos exigen autorización. Falta limitar los envíos públicos (P-05). |
| Privacidad | El directorio publica solo los datos de RN-18, pero sin pedir consentimiento (P-02). |
| Integridad | Aprobar, rechazar y editar solicitudes usa transacciones. |
| Rendimiento | Las ofertas y solicitudes se paginan. El directorio y los casos se cargan completos y se filtran en el navegador. |
| Trazabilidad | Solo las solicitudes guardan responsable y fecha de revisión, y solo la última. |
| Posicionamiento | La página pública incluye metadatos y datos estructurados, y figura en el mapa del sitio. |

---

## 13. Pruebas

Resultado del 29 de diciembre de 2026, sobre bases temporales: **32 pruebas correctas, 301 aserciones**.

| Archivo | Pruebas | Cubre |
| :--- | :---: | :--- |
| `AdminJobsBulkActionsTest` | 7 | Eliminación masiva, vaciado y acceso sin sesión |
| `JobVacancySubmissionTest` | 19 | Envío público, validación, aprobación, edición, rechazo, permisos de los tres submódulos, vaciado con solicitudes vinculadas y privacidad del directorio |
| `SuccessStoryManagementTest` | 6 | Alta, saneado, galería, publicación y eliminación |

> **Peligro:** `phpunit.xml` tiene comentadas las líneas de SQLite, así que las pruebas usan la base definida en `.env`. `AdminJobsBulkActionsTest` usa `RefreshDatabase`, que **borra y vuelve a crear todas las tablas**. Configure antes una base exclusiva para pruebas.

Las otras dos suites usan `DatabaseTransactions` y necesitan que las tablas ya existan.

**Sin pruebas automatizadas:** búsqueda automática, y alta y edición de ofertas.

---

## 14. Problemas conocidos y mejoras

P-01 y P-03 (permisos y vaciado de la tabla) se corrigieron el 29 de diciembre de 2026.

«Reproducido» indica que se comprobó en una copia temporal con datos ficticios; «Por código», que se dedujo de su lectura.

| Código | Prioridad | Problema | Evidencia | Mejora propuesta |
| :--- | :---: | :--- | :--- | :--- |
| P-02 | Media | El directorio muestra teléfono, correo y CV sin pedir consentimiento, y no permite excluirse. La exposición de DNI, nacimiento, correo personal y dirección ya se corrigió. | Por código | Pedir consentimiento para aparecer y revisar el cumplimiento de la Ley N.º 29733. |
| P-04 | Media | `job_offers.url` admite 255 caracteres, pero los formularios aceptan 500. Con enlaces más largos fallan el guardado y la aprobación. | Reproducido | Ampliar la columna a 500 caracteres. |
| P-05 | Media | El formulario público no limita la cantidad de envíos. | Por código | Aplicar `throttle`, como en el Libro de Reclamaciones. |
| P-06 | Media | El formulario no avisa a la empresa de que su nombre de contacto, correo y teléfono se publicarán. | Por código | Añadir el aviso y una casilla de aceptación. |
| P-07 | Baja | Una oferta sin enlace muestra igualmente el botón **Postular**. | Por código | Ocultarlo cuando la URL sea `#`. |
| P-08 | Baja | Las ofertas no vencen y las empresas no reciben aviso de la revisión. | Por código | Desactivar las vencidas con una tarea programada y enviar un correo al revisar. |
| P-09 | Baja | Las ofertas encontradas en portales se publican sin revisión. | Por código | Crearlas inactivas. |
| P-10 | Baja | Al cambiar los filtros de Ofertas, la selección se conserva aunque las filas dejen de verse, y pueden eliminarse sin querer. | Reproducido | Vaciar la selección al filtrar. |
