-- Copia local de las imágenes de Meta. Las URLs de scontent/fbcdn/cdninstagram
-- vienen firmadas y vencen a los pocos días ("URL signature expired"), así que al
-- importar se descarga una copia a storage/media/ y se guarda acá su nombre de archivo.
-- La URL original se conserva como respaldo.

ALTER TABLE anuncios
    ADD COLUMN imagen_local VARCHAR(60) NULL AFTER image_url;

ALTER TABLE meta_publicaciones
    ADD COLUMN imagen_local VARCHAR(60) NULL AFTER imagen_url;
