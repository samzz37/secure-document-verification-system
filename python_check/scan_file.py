#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
scan_file.py - Optimized version with better error handling
"""

import sys
import os
import logging

# Try to import PyPDF2 with helpful error message
try:
    from PyPDF2 import PdfReader
    PDF_SUPPORT = True
except ImportError:
    PDF_SUPPORT = False
    print("Warning: PyPDF2 not installed. PDF scanning disabled.")
    print("Install with: pip install PyPDF2")

# Configure logging
logging.basicConfig(level=logging.ERROR)

def scan_pdf(file_path):
    """Scan a PDF for dangerous keywords"""
    if not PDF_SUPPORT:
        return "PDF scanning unavailable - PyPDF2 not installed"
    
    if not os.path.exists(file_path):
        return "File Not Found"
    
    if not os.access(file_path, os.R_OK):
        return "File Not Readable"
    
    keywords = {"malware", "virus", "danger", "threat", "attack", "exploit"}
    
    try:
        text_content = []
        
        with open(file_path, "rb") as f:
            pdf = PdfReader(f)
            
            if pdf.is_encrypted:
                try:
                    pdf.decrypt('')
                except:
                    return "File is Encrypted"
            
            for page_num, page in enumerate(pdf.pages):
                try:
                    page_text = page.extract_text()
                    if page_text and page_text.strip():
                        text_content.append(page_text.lower())
                except Exception as e:
                    logging.warning(f"Error extracting text from page {page_num}: {e}")
                    continue
        
        full_text = " ".join(text_content) if text_content else ""
        
        if any(keyword in full_text for keyword in keywords):
            return "File is Danger"
        
        return "File is Safe"
        
    except Exception as e:
        logging.error(f"Scan error for {file_path}: {e}")
        return f"Scan Error: {str(e)}"

def main():
    if len(sys.argv) < 2:
        print("Usage: python scan_file.py <file_path>")
        sys.exit(1)
    
    file_path = sys.argv[1]
    alert_msg = scan_pdf(file_path)
    print(alert_msg)

if __name__ == "__main__":
    main()