#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
verify_documents.py - With better error handling
"""

import os
import hashlib
import sys
import logging
from pathlib import Path

# Try to import with helpful error messages
try:
    import mysql.connector
    from mysql.connector import Error
    MYSQL_SUPPORT = True
except ImportError:
    MYSQL_SUPPORT = False
    print("Warning: mysql-connector-python not installed.")
    print("Install with: pip install mysql-connector-python")

try:
    from PyPDF2 import PdfReader
    PDF_SUPPORT = True
except ImportError:
    PDF_SUPPORT = False
    print("Warning: PyPDF2 not installed.")
    print("Install with: pip install PyPDF2")

# Configure logging
logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s - %(levelname)s - %(message)s',
    handlers=[
        logging.FileHandler('document_verification.log'),
        logging.StreamHandler()
    ]
)

# ---------- CONFIGURATION ----------
DB_CONFIG = {
    'host': 'localhost',
    'user': 'root',
    'password': '',
    'database': 'digital',
}

DOCUMENT_FOLDER = "uploads"
CHUNK_SIZE = 8192

def check_prerequisites():
    """Check if all required modules are available"""
    if not MYSQL_SUPPORT:
        print("ERROR: MySQL connector not installed. Cannot proceed.")
        return False
    if not PDF_SUPPORT:
        print("ERROR: PyPDF2 not installed. Cannot proceed.")
        return False
    return True

def get_db_connection():
    """Create database connection"""
    try:
        conn = mysql.connector.connect(**DB_CONFIG)
        return conn
    except Error as e:
        logging.error(f"Failed to connect to database: {e}")
        return None

def calculate_hash(file_path):
    """Calculate SHA-256 hash of a file"""
    sha256 = hashlib.sha256()
    try:
        with open(file_path, "rb") as f:
            for chunk in iter(lambda: f.read(CHUNK_SIZE), b""):
                sha256.update(chunk)
        return sha256.hexdigest()
    except Exception as e:
        logging.error(f"Error reading file {file_path}: {e}")
        return None

def is_valid_pdf(file_path):
    """Check if PDF is valid and readable"""
    try:
        with open(file_path, 'rb') as f:
            reader = PdfReader(f)
            num_pages = len(reader.pages)
            return True, num_pages
    except Exception as e:
        return False, str(e)

def main():
    """Main verification function"""
    if not check_prerequisites():
        return False
    
    logging.info("Starting document verification...")
    
    if not os.path.exists(DOCUMENT_FOLDER):
        logging.error(f"Uploads folder '{DOCUMENT_FOLDER}' not found")
        return False
    
    conn = get_db_connection()
    if not conn:
        return False
    
    cursor = conn.cursor(dictionary=True)
    
    try:
        pdf_files = []
        for file in os.listdir(DOCUMENT_FOLDER):
            if file.lower().endswith('.pdf'):
                file_path = os.path.join(DOCUMENT_FOLDER, file)
                if os.path.isfile(file_path):
                    pdf_files.append((file, file_path))
        
        logging.info(f"Found {len(pdf_files)} PDF files to process")
        
        stats = {
            'processed': 0,
            'duplicates': 0,
            'corrupted': 0,
            'new': 0,
            'errors': 0
        }
        
        for file_name, file_path in pdf_files:
            try:
                logging.info(f"Processing: {file_name}")
                
                file_hash = calculate_hash(file_path)
                if not file_hash:
                    stats['errors'] += 1
                    continue
                
                cursor.execute(
                    "SELECT id, file_name FROM documents WHERE hash_value = %s",
                    (file_hash,)
                )
                existing = cursor.fetchone()
                
                if existing:
                    alert_msg = "⚠️ Duplicate document detected"
                    cursor.execute(
                        "UPDATE documents SET alert_message = %s WHERE id = %s",
                        (alert_msg, existing['id'])
                    )
                    conn.commit()
                    logging.warning(f"DUPLICATE: {file_name}")
                    stats['duplicates'] += 1
                    continue
                
                is_valid, result = is_valid_pdf(file_path)
                
                if not is_valid:
                    alert_msg = f"❌ Corrupted PDF: {result}"
                    cursor.execute(
                        "INSERT INTO documents (file_name, file_path, hash_value, alert_message) VALUES (%s, %s, %s, %s)",
                        (file_name, file_path, file_hash, alert_msg)
                    )
                    conn.commit()
                    logging.error(f"CORRUPTED: {file_name}")
                    stats['corrupted'] += 1
                else:
                    cursor.execute(
                        "INSERT INTO documents (file_name, file_path, hash_value, alert_message) VALUES (%s, %s, %s, %s)",
                        (file_name, file_path, file_hash, 'File is Safe')
                    )
                    conn.commit()
                    logging.info(f"NEW: {file_name} - {result} pages")
                    stats['new'] += 1
                
                stats['processed'] += 1
                
            except Exception as e:
                logging.error(f"Error processing {file_name}: {e}")
                stats['errors'] += 1
                conn.rollback()
        
        logging.info("=" * 50)
        logging.info("VERIFICATION COMPLETE")
        logging.info(f"Processed: {stats['processed']}")
        logging.info(f"New: {stats['new']}")
        logging.info(f"Duplicates: {stats['duplicates']}")
        logging.info(f"Corrupted: {stats['corrupted']}")
        logging.info(f"Errors: {stats['errors']}")
        logging.info("=" * 50)
        
        return True
        
    except Exception as e:
        logging.error(f"Fatal error: {e}")
        conn.rollback()
        return False
        
    finally:
        cursor.close()
        conn.close()
        logging.info("Database connection closed")

if __name__ == "__main__":
    success = main()
    sys.exit(0 if success else 1)