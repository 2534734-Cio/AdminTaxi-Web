-- =====================================================
-- Admin Taxi - DATOS DE PRUEBA para AdminTaxiDB (estructura v3)
-- Ejecutar UNA sola vez, conectado a AdminTaxiDB, con las tablas vacias.
-- Todos los usuarios de prueba tienen la contrasena:  Admin123!
-- (el hash es bcrypt, compatible con password_verify de PHP)
-- Son datos inventados; NO usar en produccion.
-- =====================================================

DECLARE @hash NVARCHAR(255) = '$2b$12$JEHlzxO4e6A8frKtaB9PZO9TvFhfZ18LM3Gl11Gnpx4v4d8/2j1ym';

-- 1) USUARIOS (varios sin correo a proposito: prueba el indice filtrado)
INSERT INTO Usuarios (NombreUsuario, Correo, PasswordHash, Rol) VALUES
('admin',    'admin@admintaxi.test',    @hash, 'Administrador'),
('chofer1',  'chofer1@admintaxi.test',  @hash, 'Conductor'),
('chofer2',  NULL,                      @hash, 'Conductor'),
('chofer3',  NULL,                      @hash, 'Conductor'),
('chofer4',  NULL,                      @hash, 'Conductor'),
('cliente1', 'cliente1@admintaxi.test', @hash, 'Cliente');

-- 2) AUTOMOVILES (coordenadas cerca del centro de Tulancingo)
INSERT INTO Automoviles (NumeroUnidad, Placas, Marca, Modelo, Anio, Latitud, Longitud, UltimaUbicacion) VALUES
('U-01', 'ABC-101-A', 'Nissan', 'Tsuru',   2015, 20.0840000, -98.3630000, SYSDATETIME()),
('U-02', 'ABC-102-B', 'Nissan', 'Versa',   2018, 20.0830000, -98.3650000, SYSDATETIME()),
('U-03', 'ABC-103-C', 'Chevrolet', 'Aveo', 2016, NULL, NULL, NULL),
('U-04', 'ABC-104-D', 'Nissan', 'March',   2017, NULL, NULL, NULL);

-- 3) CONDUCTORES (uno por cada estado)
INSERT INTO Conductores (IdUsuario, IdAutomovil, Nombre, Telefono, Estado) VALUES
((SELECT IdUsuario FROM Usuarios WHERE NombreUsuario = 'chofer1'),
 (SELECT IdAutomovil FROM Automoviles WHERE NumeroUnidad = 'U-01'),
 'Conductor Uno',   '7750000001', 'Disponible'),
((SELECT IdUsuario FROM Usuarios WHERE NombreUsuario = 'chofer2'),
 (SELECT IdAutomovil FROM Automoviles WHERE NumeroUnidad = 'U-02'),
 'Conductor Dos',   '7750000002', 'EnServicio'),
((SELECT IdUsuario FROM Usuarios WHERE NombreUsuario = 'chofer3'),
 (SELECT IdAutomovil FROM Automoviles WHERE NumeroUnidad = 'U-03'),
 'Conductor Tres',  '7750000003', 'Disponible'),
((SELECT IdUsuario FROM Usuarios WHERE NombreUsuario = 'chofer4'),
 (SELECT IdAutomovil FROM Automoviles WHERE NumeroUnidad = 'U-04'),
 'Conductor Cuatro','7750000004', 'Averiado');

-- 4) CLIENTES (uno enlazado al usuario cliente1)
INSERT INTO Clientes (IdUsuario, Nombre, Telefono, Direccion, Referencia, EsFrecuente) VALUES
((SELECT IdUsuario FROM Usuarios WHERE NombreUsuario = 'cliente1'),
 'Cliente Frecuente Uno', '7751110001', 'Calle Hidalgo 10, Centro', 'Casa azul, porton negro', 1),
(NULL, 'Cliente Frecuente Dos', '7751110002', 'Av. Juarez 120, Centro', 'Frente a la farmacia', 1),
(NULL, 'Cliente Ocasional',     '7751110003', 'Calle Morelos 45, Col. Jardines', 'Esquina con tienda', 0),
(NULL, 'Cliente Tres',          '7751110004', 'Calle Reforma 8, Col. Vista Hermosa', NULL, 0);

-- 5) TURNOS (uno cerrado ayer y uno abierto hoy)
DECLARE @admin INT = (SELECT IdUsuario FROM Usuarios WHERE NombreUsuario = 'admin');

INSERT INTO Turnos (FechaInicio, FechaCierre, IdUsuarioInicio, IdUsuarioCierre, Observaciones) VALUES
(DATEADD(DAY, -1, DATEADD(HOUR, -10, SYSDATETIME())), DATEADD(DAY, -1, SYSDATETIME()), @admin, @admin, 'Turno de prueba cerrado'),
(DATEADD(HOUR, -3, SYSDATETIME()), NULL, @admin, NULL, NULL);

DECLARE @turnoCerrado INT = (SELECT TOP 1 IdTurno FROM Turnos WHERE FechaCierre IS NOT NULL ORDER BY IdTurno);
DECLARE @turnoAbierto INT = (SELECT TOP 1 IdTurno FROM Turnos WHERE FechaCierre IS NULL ORDER BY IdTurno DESC);

-- Ids de conductores y clientes para usar abajo
DECLARE @c1 INT = (SELECT c.IdConductor FROM Conductores c JOIN Usuarios u ON u.IdUsuario = c.IdUsuario WHERE u.NombreUsuario = 'chofer1');
DECLARE @c2 INT = (SELECT c.IdConductor FROM Conductores c JOIN Usuarios u ON u.IdUsuario = c.IdUsuario WHERE u.NombreUsuario = 'chofer2');
DECLARE @c3 INT = (SELECT c.IdConductor FROM Conductores c JOIN Usuarios u ON u.IdUsuario = c.IdUsuario WHERE u.NombreUsuario = 'chofer3');
DECLARE @c4 INT = (SELECT c.IdConductor FROM Conductores c JOIN Usuarios u ON u.IdUsuario = c.IdUsuario WHERE u.NombreUsuario = 'chofer4');
DECLARE @a1 INT = (SELECT IdAutomovil FROM Automoviles WHERE NumeroUnidad = 'U-01');
DECLARE @a2 INT = (SELECT IdAutomovil FROM Automoviles WHERE NumeroUnidad = 'U-02');
DECLARE @a3 INT = (SELECT IdAutomovil FROM Automoviles WHERE NumeroUnidad = 'U-03');
DECLARE @k1 INT = (SELECT IdCliente FROM Clientes WHERE Telefono = '7751110001');
DECLARE @k2 INT = (SELECT IdCliente FROM Clientes WHERE Telefono = '7751110002');
DECLARE @k3 INT = (SELECT IdCliente FROM Clientes WHERE Telefono = '7751110003');

-- 6) ROL DE SALIDA (turno abierto: conductores 1 y 3 esperando en la fila)
INSERT INTO RolSalida (IdTurno, IdConductor, Posicion, HoraLlegada) VALUES
(@turnoAbierto, @c1, 1, DATEADD(MINUTE, -40, SYSDATETIME())),
(@turnoAbierto, @c3, 2, DATEADD(MINUTE, -15, SYSDATETIME()));

-- 7) SERVICIOS
-- Turno cerrado (ayer): 2 completados
INSERT INTO Servicios (IdTurno, IdCliente, IdConductor, IdAutomovil, IdUsuarioDespacha, Origen, Direccion, Referencia, TelefonoContacto, Estado, FechaCreacion, FechaAsignacion, FechaCompletado) VALUES
(@turnoCerrado, @k1, @c1, @a1, @admin, 'Base', 'Calle Hidalgo 10, Centro', 'Casa azul', '7751110001', 'Completado',
   DATEADD(HOUR, -30, SYSDATETIME()), DATEADD(HOUR, -30, SYSDATETIME()), DATEADD(HOUR, -29, SYSDATETIME())),
(@turnoCerrado, @k2, @c2, @a2, @admin, 'Base', 'Av. Juarez 120, Centro', 'Frente a la farmacia', '7751110002', 'Completado',
   DATEADD(HOUR, -28, SYSDATETIME()), DATEADD(HOUR, -28, SYSDATETIME()), DATEADD(HOUR, -27, SYSDATETIME()));

-- Turno abierto (hoy): un servicio en cada estado
INSERT INTO Servicios (IdTurno, IdCliente, IdConductor, IdAutomovil, IdUsuarioDespacha, Origen, Direccion, Referencia, TelefonoContacto, LatitudOrigen, LongitudOrigen, Estado, FechaCreacion, FechaAsignacion, FechaCompletado) VALUES
(@turnoAbierto, @k3, NULL, NULL, @admin, 'Base', 'Calle Morelos 45, Col. Jardines', 'Esquina con tienda', '7751110003', NULL, NULL, 'Pendiente',
   DATEADD(MINUTE, -5, SYSDATETIME()), NULL, NULL),
(@turnoAbierto, @k1, @c1, @a1, @admin, 'AppCliente', 'Calle Hidalgo 10, Centro', 'Casa azul', '7751110001', 20.0841000, -98.3632000, 'Asignado',
   DATEADD(MINUTE, -20, SYSDATETIME()), DATEADD(MINUTE, -19, SYSDATETIME()), NULL),
(@turnoAbierto, @k2, @c2, @a2, @admin, 'Base', 'Av. Juarez 120, Centro', 'Frente a la farmacia', '7751110002', NULL, NULL, 'EnCamino',
   DATEADD(MINUTE, -30, SYSDATETIME()), DATEADD(MINUTE, -29, SYSDATETIME()), NULL),
(@turnoAbierto, @k1, @c3, @a3, @admin, 'Base', 'Calle Hidalgo 10, Centro', 'Casa azul', '7751110001', NULL, NULL, 'Completado',
   DATEADD(MINUTE, -120, SYSDATETIME()), DATEADD(MINUTE, -119, SYSDATETIME()), DATEADD(MINUTE, -90, SYSDATETIME())),
(@turnoAbierto, @k3, NULL, NULL, @admin, 'Base', 'Calle Morelos 45, Col. Jardines', NULL, '7751110003', NULL, NULL, 'Cancelado',
   DATEADD(MINUTE, -150, SYSDATETIME()), NULL, NULL);

-- Servicio reasignado: se le quito al conductor 4 (averiado) y paso al 3
INSERT INTO Servicios (IdTurno, IdCliente, IdConductor, IdAutomovil, IdUsuarioDespacha, Origen, Direccion, Referencia, TelefonoContacto, Estado, FechaCreacion, FechaAsignacion) VALUES
(@turnoAbierto, @k2, @c3, @a3, @admin, 'Base', 'Av. Juarez 120, Centro', 'Frente a la farmacia', '7751110002', 'Reasignado',
   DATEADD(MINUTE, -60, SYSDATETIME()), DATEADD(MINUTE, -45, SYSDATETIME()));
DECLARE @servReasignado INT = SCOPE_IDENTITY();

INSERT INTO ServicioReasignaciones (IdServicio, IdConductorAnterior, IdConductorNuevo, IdUsuario, Motivo) VALUES
(@servReasignado, @c4, @c3, @admin, 'La unidad U-04 se averio');

-- 8) INCIDENCIAS
INSERT INTO Incidencias (IdConductor, IdServicio, Tipo, Descripcion, Fecha, Atendida) VALUES
(@c4, @servReasignado, 'Averia',   'Se descompuso el auto en el camino',  DATEADD(MINUTE, -50, SYSDATETIME()), 0),
(@c2, NULL,            'Ausencia', 'Aviso que llegara tarde al siguiente turno', DATEADD(HOUR, -5, SYSDATETIME()), 1);

-- 9) CUOTAS DE PAGO DE RADIO (una pagada y una pendiente por conductor)
INSERT INTO CuotasRadio (IdConductor, FechaCuota, Monto, Pagada, FechaPago) VALUES
(@c1, CAST(DATEADD(DAY, -7, SYSDATETIME()) AS DATE), 150.00, 1, DATEADD(DAY, -7, SYSDATETIME())),
(@c1, CAST(SYSDATETIME() AS DATE),                   150.00, 0, NULL),
(@c2, CAST(DATEADD(DAY, -7, SYSDATETIME()) AS DATE), 150.00, 1, DATEADD(DAY, -6, SYSDATETIME())),
(@c2, CAST(SYSDATETIME() AS DATE),                   150.00, 0, NULL),
(@c3, CAST(SYSDATETIME() AS DATE),                   150.00, 0, NULL),
(@c4, CAST(SYSDATETIME() AS DATE),                   150.00, 0, NULL);

-- Comprobacion rapida: debe mostrar cuantos registros hay por tabla
SELECT 'Usuarios' AS Tabla, COUNT(*) AS Registros FROM Usuarios
UNION ALL SELECT 'Automoviles', COUNT(*) FROM Automoviles
UNION ALL SELECT 'Conductores', COUNT(*) FROM Conductores
UNION ALL SELECT 'Clientes', COUNT(*) FROM Clientes
UNION ALL SELECT 'Turnos', COUNT(*) FROM Turnos
UNION ALL SELECT 'RolSalida', COUNT(*) FROM RolSalida
UNION ALL SELECT 'Servicios', COUNT(*) FROM Servicios
UNION ALL SELECT 'ServicioReasignaciones', COUNT(*) FROM ServicioReasignaciones
UNION ALL SELECT 'Incidencias', COUNT(*) FROM Incidencias
UNION ALL SELECT 'CuotasRadio', COUNT(*) FROM CuotasRadio;
