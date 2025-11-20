import mysql.connector
from mysql.connector import Error

print("📡 Iniciando prueba de conexión...")

try:
    conn = mysql.connector.connect(
        host="127.0.0.1",
        port=3306,
        user="root",
        password="",  # Cambia si tienes contraseña
        database="search_engine",
        connection_timeout=5
    )
    if conn.is_connected():
        print("✅ Conexión exitosa a MySQL desde Python")
        cursor = conn.cursor()
        cursor.execute("SHOW TABLES;")
        tablas = cursor.fetchall()
        if tablas:
            for table in tablas:
                print(f"📄 Tabla encontrada: {table[0]}")
        else:
            print("ℹ️ La base de datos está vacía o no tiene tablas.")
        conn.close()
    else:
        print("⚠️ No se pudo conectar a la base de datos, pero no lanzó error.")
except Error as e:
    print("❌ Error de conexión a MySQL:", e)
except Exception as ex:
    print("❌ Error inesperado:", ex)
