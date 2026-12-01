-- =====================================================
-- Admin Taxi - Radio Taxi "Base 50"
-- Base de datos: AdminTaxiDB (SQL Server / Azure SQL)
-- Versión 3: v2 del equipo + correcciones
--   * Correo y GoogleId unicos solo cuando tienen valor (indices filtrados)
--   * Tabla ServicioReasignaciones (historial de reasignaciones)
--   * Servicios: Origen y coordenadas por si el cliente pide desde la app
-- Ejecutar conectado a AdminTaxiDB (no a master)
-- =====================================================

-- 1) USUARIOS (Administrador, Conductor y Cliente)
CREATE TABLE Usuarios (
    IdUsuario        INT IDENTITY(1,1) PRIMARY KEY,
    NombreUsuario    NVARCHAR(50)  NOT NULL UNIQUE,
    Correo           NVARCHAR(150) NULL,            -- NULL permitido; unico solo si tiene valor (ver indice)
    PasswordHash     NVARCHAR(255) NULL,
    GoogleId         NVARCHAR(100) NULL,            -- unico solo si tiene valor (ver indice)
    Rol              NVARCHAR(20)  NOT NULL
                     CHECK (Rol IN ('Administrador', 'Conductor', 'Cliente')),
    FcmToken         NVARCHAR(255) NULL,            -- Token Firebase Push (RFM-13)
    Activo           BIT           NOT NULL DEFAULT 1,
    IntentosFallidos INT           NOT NULL DEFAULT 0,
    BloqueadoHasta   DATETIME2     NULL,
    FechaCreacion    DATETIME2     NOT NULL DEFAULT SYSDATETIME()
);
CREATE UNIQUE INDEX UX_Usuarios_Correo   ON Usuarios(Correo)   WHERE Correo   IS NOT NULL;
CREATE UNIQUE INDEX UX_Usuarios_GoogleId ON Usuarios(GoogleId) WHERE GoogleId IS NOT NULL;

-- 2) AUTOMOVILES (incluye coordenadas GPS)
CREATE TABLE Automoviles (
    IdAutomovil      INT IDENTITY(1,1) PRIMARY KEY,
    NumeroUnidad     NVARCHAR(10)  NOT NULL UNIQUE,
    Placas           NVARCHAR(15)  NOT NULL UNIQUE,
    Marca            NVARCHAR(50)  NULL,
    Modelo           NVARCHAR(50)  NULL,
    Anio             INT           NULL,
    Latitud          DECIMAL(10,7) NULL,
    Longitud         DECIMAL(10,7) NULL,
    UltimaUbicacion  DATETIME2     NULL,
    Activo           BIT           NOT NULL DEFAULT 1
);

-- 3) CONDUCTORES
CREATE TABLE Conductores (
    IdConductor   INT IDENTITY(1,1) PRIMARY KEY,
    IdUsuario     INT           NULL REFERENCES Usuarios(IdUsuario),
    IdAutomovil   INT           NULL REFERENCES Automoviles(IdAutomovil),
    Nombre        NVARCHAR(100) NOT NULL,
    Telefono      NVARCHAR(20)  NULL,
    Estado        NVARCHAR(20)  NOT NULL DEFAULT 'Ausente'
                  CHECK (Estado IN ('Disponible', 'EnServicio', 'Averiado', 'Ausente')),
    Activo        BIT           NOT NULL DEFAULT 1,
    FechaAlta     DATETIME2     NOT NULL DEFAULT SYSDATETIME()
);

-- 4) CLIENTES
CREATE TABLE Clientes (
    IdCliente     INT IDENTITY(1,1) PRIMARY KEY,
    IdUsuario     INT           NULL REFERENCES Usuarios(IdUsuario),
    Nombre        NVARCHAR(100) NOT NULL,
    Telefono      NVARCHAR(20)  NOT NULL,
    Direccion     NVARCHAR(200) NULL,
    Referencia    NVARCHAR(200) NULL,
    EsFrecuente   BIT           NOT NULL DEFAULT 0,
    FechaAlta     DATETIME2     NOT NULL DEFAULT SYSDATETIME()
);
CREATE INDEX IX_Clientes_Nombre   ON Clientes(Nombre);
CREATE INDEX IX_Clientes_Telefono ON Clientes(Telefono);

-- 5) TURNOS
CREATE TABLE Turnos (
    IdTurno          INT IDENTITY(1,1) PRIMARY KEY,
    FechaInicio      DATETIME2     NOT NULL DEFAULT SYSDATETIME(),
    FechaCierre      DATETIME2     NULL,            -- NULL = turno abierto
    IdUsuarioInicio  INT           NOT NULL REFERENCES Usuarios(IdUsuario),
    IdUsuarioCierre  INT           NULL REFERENCES Usuarios(IdUsuario),
    Observaciones    NVARCHAR(500) NULL
);

-- 6) ROL DE SALIDA
CREATE TABLE RolSalida (
    IdRolSalida   INT IDENTITY(1,1) PRIMARY KEY,
    IdTurno       INT           NOT NULL REFERENCES Turnos(IdTurno),
    IdConductor   INT           NOT NULL REFERENCES Conductores(IdConductor),
    Posicion      INT           NOT NULL,
    HoraLlegada   DATETIME2     NOT NULL DEFAULT SYSDATETIME(),
    HoraSalida    DATETIME2     NULL                -- NULL = sigue en la fila
);
CREATE INDEX IX_RolSalida_Turno ON RolSalida(IdTurno, Posicion);

-- 7) SERVICIOS
CREATE TABLE Servicios (
    IdServicio         INT IDENTITY(1,1) PRIMARY KEY,
    IdTurno            INT           NOT NULL REFERENCES Turnos(IdTurno),
    IdCliente          INT           NULL REFERENCES Clientes(IdCliente),
    IdConductor        INT           NULL REFERENCES Conductores(IdConductor),
    IdAutomovil        INT           NULL REFERENCES Automoviles(IdAutomovil),
    IdUsuarioDespacha  INT           NULL REFERENCES Usuarios(IdUsuario),
    Origen             NVARCHAR(20)  NOT NULL DEFAULT 'Base'
                       CHECK (Origen IN ('Base', 'AppCliente')),  -- quien creo el servicio
    Direccion          NVARCHAR(200) NOT NULL,
    Referencia         NVARCHAR(200) NULL,
    TelefonoContacto   NVARCHAR(20)  NULL,
    LatitudOrigen      DECIMAL(10,7) NULL,          -- punto de recogida (si lo manda la app)
    LongitudOrigen     DECIMAL(10,7) NULL,
    Estado             NVARCHAR(20)  NOT NULL DEFAULT 'Pendiente'
                       CHECK (Estado IN ('Pendiente', 'Asignado', 'EnCamino',
                                         'Completado', 'Reasignado', 'Cancelado')),
    FechaCreacion      DATETIME2     NOT NULL DEFAULT SYSDATETIME(),
    FechaAsignacion    DATETIME2     NULL,
    FechaCompletado    DATETIME2     NULL
);
CREATE INDEX IX_Servicios_Turno     ON Servicios(IdTurno);
CREATE INDEX IX_Servicios_Conductor ON Servicios(IdConductor, FechaCreacion);

-- 7.1) HISTORIAL DE REASIGNACIONES (a quien se le quito y a quien pasó)
CREATE TABLE ServicioReasignaciones (
    IdReasignacion       INT IDENTITY(1,1) PRIMARY KEY,
    IdServicio           INT           NOT NULL REFERENCES Servicios(IdServicio),
    IdConductorAnterior  INT           NOT NULL REFERENCES Conductores(IdConductor),
    IdConductorNuevo     INT           NULL REFERENCES Conductores(IdConductor),  -- NULL si quedo sin asignar
    IdUsuario            INT           NULL REFERENCES Usuarios(IdUsuario),       -- quien reasigno
    Motivo               NVARCHAR(200) NULL,
    Fecha                DATETIME2     NOT NULL DEFAULT SYSDATETIME()
);
CREATE INDEX IX_Reasignaciones_Servicio ON ServicioReasignaciones(IdServicio);

-- 8) INCIDENCIAS
CREATE TABLE Incidencias (
    IdIncidencia  INT IDENTITY(1,1) PRIMARY KEY,
    IdConductor   INT           NOT NULL REFERENCES Conductores(IdConductor),
    IdServicio    INT           NULL REFERENCES Servicios(IdServicio),
    Tipo          NVARCHAR(20)  NOT NULL
                  CHECK (Tipo IN ('Averia', 'Ausencia', 'Otro')),
    Descripcion   NVARCHAR(500) NULL,
    Fecha         DATETIME2     NOT NULL DEFAULT SYSDATETIME(),
    Atendida      BIT           NOT NULL DEFAULT 0
);

-- 9) CUOTAS DE "PAGO DE RADIO"
CREATE TABLE CuotasRadio (
    IdCuota       INT IDENTITY(1,1) PRIMARY KEY,
    IdConductor   INT           NOT NULL REFERENCES Conductores(IdConductor),
    FechaCuota    DATE          NOT NULL,
    Monto         DECIMAL(10,2) NOT NULL,
    Pagada        BIT           NOT NULL DEFAULT 0,
    FechaPago     DATETIME2     NULL
);
CREATE INDEX IX_CuotasRadio_Conductor ON CuotasRadio(IdConductor, FechaCuota);
