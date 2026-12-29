# Generador local de bitácoras SA

El script `generar_bitacora.py` crea siempre 100 folios criptográficamente
aleatorios (50 hojas carta, dos folios por hoja), superpone los QR sobre
`D:\SA\arte\bitacora.pdf` y guarda el resultado en
`D:\SA\arte\bitacora`.

## Preparación

```powershell
py -m pip install -r D:\Proyectos\plataformaFI\tools\sa\requirements.txt
```

## Ejecución

```powershell
py D:\Proyectos\plataformaFI\tools\sa\generar_bitacora.py
```

Cada ejecución produce un PDF y un TXT del lote. `folios_usados.txt` es el
historial acumulado: no debe borrarse ni editarse, pues evita reutilizar
folios en ejecuciones posteriores. Un archivo de bloqueo evita ejecuciones
simultáneas. Los folios contienen aproximadamente 129 bits de entropía y el
QR apunta a `https://fingenieria.mx/public/fila/sa/reg.php?<folio>`.

El folio no concede acceso al expediente. Quien tiene la hoja puede enviar su
oficio desde el QR; el seguimiento lo ve cuando la Subdirección lo confirma
(`docs/CASOS_DEL_CUADERNO.md`).

## Después de imprimir: registrar el lote

El sitio solo acepta oficios de hojas registradas. Guarda la huella de cada
folio, nunca el folio:

```powershell
python tools\sa\registrar_folios.py D:\SA\arte\bitacora\folios_AAAAMMDD_HHMMSS_xxxxxx.txt
```

Se registran solo los lotes que de verdad se imprimieron, no los de
`descartados`.

Para otra oficina se indican su prefijo y URL, por ejemplo:

```powershell
py generar_bitacora.py --prefijo DIR --url-base "https://fingenieria.mx/public/fila/direccion/reg.php?"
```
