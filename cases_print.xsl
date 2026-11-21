<?xml version="1.0" encoding="UTF-8"?>
<!-- Turns the XML from export_cases_xml.php into a printable page. Keep it in the same folder. -->
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>

<xsl:template match="/cases_record">
<html>
<head>
  <meta charset="UTF-8"/>
  <title>Record of Cases - <xsl:value-of select="@barangay"/></title>
  <style>
    body { font-family: Arial, sans-serif; color: #1a202c; margin: 25px; font-size: 13px; }
    h1 { margin: 0; font-size: 22px; color: #16325c; }
    h2 { margin: 2px 0 10px 0; font-size: 16px; font-weight: normal; }
    .meta { color: #4a5568; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
    th { background: #16325c; color: white; text-align: left; padding: 7px; font-size: 12px; }
    td { padding: 7px; border-bottom: 1px solid #cbd5e0; vertical-align: top; }
    .summary td { border: 1px solid #cbd5e0; text-align: center; font-size: 12px; }
    .summary b { display: block; font-size: 20px; color: #16325c; }
    .emergency { color: #c53030; font-weight: bold; }
    table.detail th { width: 200px; }
    h3 { color: #16325c; margin: 18px 0 8px 0; font-size: 14px; }
    button { background: #16325c; color: white; border: none; padding: 9px 18px; border-radius: 5px; font-weight: bold; cursor: pointer; margin-bottom: 15px; }
    @media print {
      .no-print { display: none; }
      body { margin: 0; }
      th { background: #16325c !important; color: white !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      tr { page-break-inside: avoid; }
    }
    @page { size: landscape; margin: 12mm; }
  </style>
</head>
<body>

  <div class="no-print"><button onclick="window.print()">Print</button> <small>or press Ctrl + P</small></div>

  <h1><xsl:value-of select="@barangay"/></h1>
  <h2><xsl:choose><xsl:when test="filters/case != ''">Case Report - <xsl:value-of select="filters/case"/></xsl:when><xsl:otherwise>Record of Cases</xsl:otherwise></xsl:choose></h2>
  <div class="meta">
    Generated: <xsl:value-of select="@generated"/>
    <xsl:if test="@generated_by != ''"> by <xsl:value-of select="@generated_by"/></xsl:if>
    <xsl:if test="filters/case = ''"><br/>
    Filters:
    <xsl:if test="filters/category != ''">Case: <b><xsl:value-of select="filters/category"/></b> &#160;</xsl:if>
    <xsl:if test="filters/status != ''">Status: <b><xsl:value-of select="filters/status"/></b> &#160;</xsl:if>
    <xsl:if test="filters/from != ''">From: <b><xsl:value-of select="filters/from"/></b> &#160;</xsl:if>
    <xsl:if test="filters/to != ''">To: <b><xsl:value-of select="filters/to"/></b> &#160;</xsl:if>
    <xsl:if test="filters/search != ''">Search: <b><xsl:value-of select="filters/search"/></b> &#160;</xsl:if>
    <xsl:if test="filters/category = '' and filters/status = '' and filters/from = '' and filters/to = '' and filters/search = ''">none (all cases)</xsl:if>
    </xsl:if>
  </div>

  <xsl:if test="filters/case != ''">
    <xsl:for-each select="cases/case">
      <table class="detail">
        <tr><th>Reference</th><td><xsl:value-of select="reference"/></td></tr>
        <tr><th>Type</th><td><xsl:value-of select="type"/></td></tr>
        <tr><th>Case</th><td><xsl:value-of select="category"/><xsl:if test="specific_type != ''"> (<xsl:value-of select="specific_type"/>)</xsl:if></td></tr>
        <tr><th>Description</th><td><xsl:value-of select="description"/></td></tr>
        <tr><th>Location</th><td><xsl:value-of select="location"/></td></tr>
        <tr><th>Inside Malagasang 1D</th><td><xsl:value-of select="inside_malagasang"/></td></tr>
        <tr><th>Priority</th><td><xsl:value-of select="priority"/></td></tr>
        <tr><th>Status</th><td><xsl:value-of select="status"/></td></tr>
        <tr><th>Ambulance</th><td><xsl:value-of select="ambulance"/></td></tr>
        <tr><th>Reported</th><td><xsl:value-of select="reported_at"/></td></tr>
        <xsl:if test="happened_at != ''"><tr><th>Happened on</th><td><xsl:value-of select="happened_at"/></td></tr></xsl:if>
        <tr><th>Reporter</th><td><xsl:value-of select="reporter"/><xsl:if test="contact != ''"> (<xsl:value-of select="contact"/>)</xsl:if></td></tr>
      </table>

      <xsl:if test="count(meetings/meeting) &gt; 0">
        <h3>Scheduled meetings</h3>
        <table>
          <tr><th>Date</th><th>Time</th><th>Reason</th><th>Status</th></tr>
          <xsl:for-each select="meetings/meeting">
            <tr><td><xsl:value-of select="date"/></td><td><xsl:value-of select="time"/></td><td><xsl:value-of select="reason"/></td><td><xsl:value-of select="status"/></td></tr>
          </xsl:for-each>
        </table>
      </xsl:if>

      <h3>Status history</h3>
      <table>
        <tr><th>Time</th><th>Changed by</th><th>Change</th></tr>
        <xsl:for-each select="history/entry">
          <tr><td><xsl:value-of select="time"/></td><td><xsl:value-of select="by"/></td><td><xsl:value-of select="change"/></td></tr>
        </xsl:for-each>
        <tr><td><xsl:value-of select="reported_at"/></td><td>System</td><td>Report received</td></tr>
      </table>
    </xsl:for-each>
  </xsl:if>

  <xsl:if test="filters/case = ''">
  <table class="summary">
    <tr>
      <td><b><xsl:value-of select="summary/total"/></b>Total cases</td>
      <td><b><xsl:value-of select="summary/emergency"/></b>Emergency</td>
      <td><b><xsl:value-of select="summary/resolved"/></b>Resolved</td>
      <xsl:for-each select="summary/by_category/category">
        <td><b><xsl:value-of select="@total"/></b><xsl:value-of select="@name"/></td>
      </xsl:for-each>
    </tr>
  </table>

  <table>
    <tr>
      <th>Ref no.</th><th>Type</th><th>Case</th><th>Description</th><th>Location</th>
      <th>Reporter</th><th>Priority</th><th>Status</th><th>Reported</th>
    </tr>
    <xsl:for-each select="cases/case">
      <tr>
        <td><xsl:value-of select="reference"/></td>
        <td>
          <xsl:choose>
            <xsl:when test="type = 'Emergency'"><span class="emergency">Emergency</span></xsl:when>
            <xsl:otherwise>Normal</xsl:otherwise>
          </xsl:choose>
        </td>
        <td>
          <xsl:value-of select="category"/>
          <xsl:if test="specific_type != ''"> (<xsl:value-of select="specific_type"/>)</xsl:if>
        </td>
        <td><xsl:value-of select="description"/></td>
        <td><xsl:value-of select="location"/></td>
        <td>
          <xsl:value-of select="reporter"/>
          <xsl:if test="contact != ''"><br/><small><xsl:value-of select="contact"/></small></xsl:if>
        </td>
        <td><xsl:value-of select="priority"/></td>
        <td><xsl:value-of select="status"/></td>
        <td><xsl:value-of select="reported_at"/></td>
      </tr>
    </xsl:for-each>
    <xsl:if test="count(cases/case) = 0">
      <tr><td colspan="9" style="text-align:center; padding:25px;">No cases found.</td></tr>
    </xsl:if>
  </table>
  </xsl:if>

</body>
</html>
</xsl:template>

</xsl:stylesheet>
