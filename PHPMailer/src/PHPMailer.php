<?php

namespace PHPMailer\PHPMailer;

class PHPMailer
{
    const ENCRYPTION_STARTTLS = 'tls';
    const ENCRYPTION_SMTPS = 'ssl';

    public $Host = '';
    public $SMTPAuth = false;
    public $Username = '';
    public $Password = '';
    public $SMTPSecure = '';
    public $Port = 587;
    public $From = '';
    public $FromName = '';
    public $Subject = '';
    public $Body = '';
    public $to = [];

    public function isSMTP()
    {
    }

    public function setFrom($email, $name = '')
    {
        $this->From = $email;
        $this->FromName = $name;
    }

    public function addAddress($email, $name = '')
    {
        $this->to[] = ['email' => $email, 'name' => $name];
    }

    public function send()
    {
        $to = $this->to[0]['email'];
        $subject = $this->Subject;
        $message = $this->Body;
        
        $headers = "From: {$this->FromName} <{$this->From}>\r\n";
        $headers .= "Reply-To: {$this->From}\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion();
        
        return mail($to, $subject, $message, $headers);
    }
}
