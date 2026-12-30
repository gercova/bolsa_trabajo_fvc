# IESTP "Francisco Vigo Caballero" — Plataforma web institucional

<p align="center">
  <img src="public/images/logo.png" alt="Logo IESTP Francisco Vigo Caballero" width="130" onerror="this.style.display='none'">
</p>

<p align="center">
  <strong>Instituto de Educación Superior Tecnológico Público "Francisco Vigo Caballero"</strong><br>
  <em>Uchiza, Tocache, Región San Martín, Perú</em>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-11-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 11">
  <img src="https://img.shields.io/badge/Inertia.js-3-9553E9?style=for-the-badge&logo=inertia&logoColor=white" alt="Inertia.js 3">
  <img src="https://img.shields.io/badge/Vue.js-3.5-4FC08D?style=for-the-badge&logo=vue.js&logoColor=white" alt="Vue 3.5">
  <img src="https://img.shields.io/badge/PHP-8.3-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.3">
  <img src="https://img.shields.io/badge/TailwindCSS-3.4-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white" alt="Tailwind CSS 3.4">
  <img src="https://img.shields.io/badge/MySQL-8.0%2B-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL 8">
</p>

Sistema que reúne en una sola aplicación el portal público del instituto, la biblioteca virtual, la bolsa de trabajo, la emisión y validación de certificados, y el panel desde el que el personal administra todo ese contenido.

La especificación completa (reglas de negocio, diccionario de datos, catálogo de rutas y pendientes) está en [PDR.md](PDR.md).

## Contenido

1. [Módulos del sistema](#1-módulos-del-sistema)
2. [Biblioteca virtual](#2-biblioteca-virtual)
3. [Usuarios y roles](#3-usuarios-y-roles)
4. [Arquitectura](#4-arquitectura)
5. [Instalación](#5-instalación)
6. [Configuración](#6-configuración)
7. [Comandos](#7-comandos)
8. [Pruebas](#8-pruebas)
9. [Despliegue](#9-despliegue)

---

## 1. Módulos del sistema

### Portal público

| Módulo | Para qué sirve | Cómo funciona | Dirección |
| :--- | :--- | :--- | :--- |
| **Inicio** | Presentar el instituto y dirigir al visitante. | Muestra el carrusel, las carreras, los aliados, las tres últimas noticias y el contador de visitas. | `/` |
| **Nosotros** | Dar a conocer la identidad y el personal. | Ocho páginas: quiénes somos, historia, organigrama, plana jerárquica, docentes, administrativos, consejo de estudiantes y locales. | `/nosotros/*` |
| **Programas de estudio** | Informar sobre las cinco carreras. | Cada carrera tiene ficha con galería, competencias, campo laboral, requisitos, módulos e itinerario formativo. | `/programas-de-estudios` |
| **Admisión** | Publicar el examen de admisión. | Muestra las convocatorias del periodo siguiente, descuenta las vacantes de CEPRE y enlaza el PDF de resultados. | `/admision-y-matricula/examen-de-admision` |
| **CEPRE** | Publicar el ciclo preparatorio. | Informa costos, duración, vacantes por carrera y fechas de simulacros. | `/admision-y-matricula/cepre-fvc` |
| **Matrículas** | Comunicar los cronogramas. | Lista la matrícula ordinaria y la extraordinaria, con costo, fechas y cupos por carrera. | `/admision-y-matricula/matriculas` |
| **Becas** | Informar beneficios y publicar beneficiarios. | Muestra las becas y las relaciones de beneficiarios en PDF, agrupadas por periodo. | `/admision-y-matriculas/becas-y-creditos` |
| **Transparencia** | Rendir cuentas. | Documentos de gestión, estadísticas de admisión, matrícula y titulación, inversión y gastos, y avance del licenciamiento. | `/transparencia/*` |
| **Libro de reclamaciones** | Recibir quejas y reclamos. | Formulario con adjunto opcional; el personal cambia su estado desde el panel. | `/transparencia/libro-de-reclamaciones` |
| **TUPA** | Consultar trámites. | Procedimientos por categoría, con requisitos, costo, porcentaje de UIT, plazo y oficina. | `/tramites/tupa` |
| **Mesa de partes** | Orientar el envío de documentos. | Arma el mensaje y lo abre en el correo o en WhatsApp. El formulario **no registra** expedientes en el sistema. | `/tramites/mesa-de-partes` |
| **Bolsa de trabajo** | Conectar a estudiantes y egresados con empresas. | Ofertas con filtros, directorio de estudiantes y egresados, casos de éxito y formulario para que una empresa proponga una vacante. | `/servicios/bolsa-de-trabajo` |
| **Casos de éxito** | Mostrar trayectorias de egresados. | Historias con galería, cita y datos del egresado. | `/casos-de-exito/{slug}` |
| **Noticias** | Difundir actividades. | Listado con buscador y página de detalle con galería. | `/blog` |
| **Validación de certificados** | Comprobar que un certificado es auténtico. | Se busca por código o DNI, o se escanea el QR. | `/validar-certificado` |
| **Enlaces institucionales** | Reunir portales de interés. | Directorio administrable. | `/servicios/enlaces-institucionales` |

### Servicios con inicio de sesión

| Módulo | Para qué sirve | Cómo funciona | Dirección |
| :--- | :--- | :--- | :--- |
| **Biblioteca virtual** | Leer libros, revistas, artículos y tesis. | Catálogo, buscador, favoritos y lector integrado. Ver la [sección 2](#2-biblioteca-virtual). | `/biblioteca` |
| **Mis certificados** | Que el estudiante consulte los suyos. | Filtra automáticamente por el usuario que inició sesión. | `/admin-certificados` |
| **Reglamento interno** | Consultar la norma vigente. | Toma el documento de gestión activo y permite descargarlo. | `/admin-reglamento-interno` |
| **Perfil** | Mantener los datos personales. | Edita datos, foto y CV. | `/admin-perfil` |

### Panel de administración

| Grupo | Módulo | Qué se gestiona | Dirección |
| :--- | :--- | :--- | :--- |
| General | Resumen general | Indicadores y actividad reciente de todo el sistema. | `/admin-dashboard` |
| Biblioteca | Biblioteca virtual | Catálogo, importación académica, lectores y reportes. | `/admin-biblioteca` |
| Admisión | Exámenes y CEPRE | Convocatorias, vacantes, simulacros, resultados, banners e importación Excel. | `/admin-exams` |
| Admisión | Matrículas | Cronogramas, cupos por carrera e importación Excel. | `/admin-matriculas` |
| Admisión | Becas | Becas y relaciones de beneficiarios. | `/admin-scholarships` |
| Trámite | TUPA | Versiones, categorías y procedimientos. | `/admin-tupa` |
| Trámite | Documentos | Documentos de gestión y sus resoluciones. | `/admin-documentos` |
| Personas | Usuarios | Cuentas, consulta de DNI, importación y borrado masivo. | `/admin-usuarios` |
| Personas | Plana docente | Asignación a carreras y coordinaciones. | `/admin-docentes-roles` |
| Personas | Consejo estudiantil | Integrantes por periodo. | `/admin-consejo-estudiantil` |
| Empresa | Datos institucionales | Identidad, contacto, redes, misión y visión. | `/admin-empresa/editar` |
| Empresa | Carrusel, historia, aliados, enlaces y áreas | Contenido institucional del portal. | `/admin-carrusel`, `/admin-historia`, `/admin-socios`, `/admin-enlaces`, `/admin-areas` |
| Programas | Programas de estudio | Ficha, galería, competencias, campo laboral, requisitos, módulos y estilo visual. | `/admin-programas` |
| Certificaciones | Certificados | Emisión, notas, impresión, exportación e importación. | `/admin-certificados` |
| Certificaciones | Cursos, módulos e itinerarios | Estructura académica de los certificados. | `/admin-cursos`, `/admin-modulos`, `/admin-itinerarios` |
| Certificaciones | Firmas y sellos | Firmantes, imágenes y cursos en los que aparecen. | `/admin-firmas-certificados` |
| Contenido | Blog | Noticias con editor de texto y galería. | `/admin-blogs` |
| Bolsa de trabajo | Ofertas laborales | Ofertas propias y búsqueda automática en portales. | `/admin-trabajos` |
| Bolsa de trabajo | Solicitudes de vacantes | Revisión de vacantes enviadas por empresas. | `/admin-solicitudes-vacantes` |
| Bolsa de trabajo | Casos de éxito | Historias de egresados. | `/admin-casos-exito` |
| Seguridad | Roles | Roles y permisos. | `/admin-roles` |
| Transparencia | Reclamos | Consulta y cambio de estado. | `/admin-reclamos` |
| Transparencia | Estadísticas y títulos | Padrones de estudiantes y titulados, con importación. | `/admin-estadisticas`, `/admin-titulos` |
| Transparencia | Licenciamiento | Fases, hitos y etapa actual. | `/admin-licenciamiento` |
| Transparencia | Inversión y gastos | Movimientos importados desde Excel. | `/admin-inversiones` |

---

## 2. Biblioteca virtual

Ofrece a estudiantes, docentes y personal un catálogo de material académico que se lee dentro de la propia plataforma. Combina documentos subidos por el instituto con publicaciones de acceso abierto importadas de repositorios externos.

**Para el lector** (`/biblioteca`, requiere iniciar sesión):

- Portada con los documentos más vistos, los más recientes, sus favoritos y sus últimas lecturas.
- Búsqueda por título, autor, descripción, editorial o ISBN, con filtros por carrera y categoría.
- "Mi biblioteca", con los documentos marcados como favoritos.
- Lector con pantalla completa, descarga y documentos relacionados.

**Para el administrador** (`/admin-biblioteca`):

- Alta manual subiendo un PDF de hasta 50 MB o indicando un enlace.
- Importación masiva por carrera, categoría o tema libre.
- Seguimiento de lectores y reportes por categoría y carrera.

**Fuentes de la importación.** El sistema consulta en paralelo OpenAlex, DOAJ, Europe PMC, Open Library, Google Scholar, Semantic Scholar y Crossref. SciELO, Redalyc y Scopus se pueden elegir como fuente, pero sus resultados se obtienen a través de OpenAlex. La búsqueda avanza por lotes cortos para no superar el tiempo de espera del servidor y conserva lo ya guardado si se interrumpe.

**Cómo se entrega un documento.** Al abrirlo, el sistema prueba en este orden:

1. El PDF guardado en el servidor.
2. La descarga desde el repositorio de origen, que queda guardada para las próximas lecturas.
3. La transmisión directa desde el origen.
4. Una **copia virtual**: un PDF de dos páginas con los datos del documento, su resumen y un QR hacia la fuente. No contiene el texto completo.

---

## 3. Usuarios y roles

El registro público solo está disponible para personas que ya figuran en el padrón de usuarios: el sistema busca el DNI y completa la cuenta existente. Se puede iniciar sesión con DNI, correo institucional o correo personal.

| Rol | Función principal |
| :--- | :--- |
| Director, Administrador, Admin | Acceso total. |
| Docente, Coordinador de Área | Programas de estudio y admisión. |
| Coordinador de Calidad | TUPA, programas y reclamos. |
| Coordinador de Empleabilidad | Bolsa de trabajo y aliados. |
| Coordinador de Educación Continua | Cursos, certificados y programas. |
| Coordinador de Investigación | Investigación. |
| Administrativo | TUPA y reclamos. |
| Estudiante, Student | Perfil, biblioteca, certificados propios, mesa de partes y reglamento. |

> **Importante:** la tabla describe los permisos asignados a cada rol. Hoy la mayoría de las rutas del panel solo comprueba que haya una sesión iniciada, no el permiso. El detalle está en la [sección 3.3 del PDR](PDR.md#33-qué-se-comprueba-hoy).

---

## 4. Arquitectura

Aplicación Laravel 11 con interfaz de una sola página: Inertia.js conecta los controladores con las páginas Vue 3, sin una API separada.

```text
Navegador (Vue 3 + Inertia + Tailwind)
        │
        ▼
Rutas web ── middleware ── FormRequests
        │
        ▼
Controladores ──► Servicios ──► APIs externas
        │         (biblioteca, copia virtual, QR, DNI)
        ▼
Modelos Eloquent ──► MySQL        Archivos ──► storage/app/public
```

| Componente | Cantidad | Ubicación |
| :--- | ---: | :--- |
| Rutas propias | 354 | `routes/web.php`, `routes/auth.php` |
| Controladores | 46 y la clase base | `app/Http/Controllers` |
| Validaciones (FormRequest) | 49 | `app/Http/Requests` |
| Modelos | 48 | `app/Models` |
| Servicios | 4 | `app/Services` |
| Importadores / clases de exportación | 7 / 12 | `app/Imports`, `app/Exports` |
| Páginas Vue | 124 (86 del panel) | `resources/js/Pages` |
| Migraciones / seeders | 60 / 30 | `database` |
| Archivos de prueba | 55 | `tests` |

Algunas vistas siguen en Blade: la impresión de certificados, el portal de certificados del estudiante, el reglamento interno, la recuperación de contraseña y los formularios de categorías y procedimientos del TUPA.

---

## 5. Instalación

**Requisitos:** PHP 8.3 con `pdo_mysql`, `mbstring`, `gd`, `xml`, `curl`, `zip` y `bcmath`; Composer; Node.js 20 o superior; MySQL 8.0 o superior.

```bash
git clone <url-del-repositorio> bolsa-fvc
cd bolsa-fvc

composer install
npm install

cp .env.example .env
php artisan key:generate
```

`.env.example` viene configurado con SQLite. Antes de migrar, cambia la conexión a MySQL, porque varias consultas usan funciones propias de ese motor (`FIELD`, `YEAR`, `REGEXP`):

```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nombre_de_la_base
DB_USERNAME=usuario
DB_PASSWORD=clave
```

```bash
php artisan migrate --seed
php artisan storage:link
composer run dev
```

> Los seeders crean cuentas con credenciales de ejemplo. Cámbialas o elimínalas antes de publicar el sistema.

---

## 6. Configuración

| Variable | Uso |
| :--- | :--- |
| `APP_URL`, `APP_ENV`, `APP_DEBUG` | Dirección y modo. En producción se fuerza HTTPS; usa `APP_DEBUG=false`. |
| `APP_TIMEZONE`, `APP_LOCALE` | Por defecto `UTC` y `en`. Para el instituto: `America/Lima` y `es`. |
| `DB_*` | Conexión a MySQL. |
| `MAIL_*` | Correo saliente, necesario para recuperar contraseñas. |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | Usan la base de datos por defecto. |
| `DECOLECTA_API_TOKEN` | Token para consultar nombres por DNI al crear usuarios. Sin él, esa consulta no funciona. |
| `DECOLECTA_API_URL` | Dirección del servicio; por defecto `https://api.decolecta.com/v1`. |

La biblioteca no necesita claves, pero el servidor debe poder salir a internet para importar documentos.

---

## 7. Comandos

| Comando | Qué hace |
| :--- | :--- |
| `composer run dev` | Inicia servidor, cola, registro de eventos y Vite. |
| `npm run build` | Compila la interfaz para producción. |
| `php artisan sitemap:generate` | Regenera `public/sitemap.xml`. Admite `--url=`. |
| `php artisan scrape:jobs {url} {fuente}` | Extrae ofertas laborales de una dirección concreta. |
| `vendor/bin/pint --dirty` | Da formato al código modificado. |

No hay tareas programadas: la búsqueda de empleos y el sitemap se ejecutan a mano.

---

## 8. Pruebas

> **Cuidado:** `phpunit.xml` no define una base de datos propia, así que las pruebas usan la del archivo `.env`. Muchas aplican `RefreshDatabase`, que **borra todas las tablas**. Crea antes un `.env.testing` que apunte a una base MySQL exclusiva para pruebas.

```bash
php artisan test --compact
php artisan test --compact tests/Feature/LibraryModuleTest.php
```

---

## 9. Despliegue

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

El servidor web debe apuntar a la carpeta `public/`, y PHP necesita permiso de escritura en `storage/` y `bootstrap/cache/`.

---

<p align="center">© 2026 IESTP "Francisco Vigo Caballero" — Uchiza, Perú</p>
