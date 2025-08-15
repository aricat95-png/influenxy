# Influenxy - Instagram Comment Exchange Platform

![Influenxy Banner](https://via.placeholder.com/800x200/ffd3a5/ffffff?text=Influenxy)

A modern PHP 8 web application built with Fat-Free Framework (F3) + Twig + Tailwind CSS, featuring glassmorphism design and intelligent Instagram comment exchange automation.

## ✨ Features

### 🤖 Intelligent Comment Exchange
- **Smart Comment Generation**: AI-powered contextual comments that sound natural
- **Realistic Timing**: Random delays (30min-8hrs) with user behavior simulation  
- **Rate Limiting**: Respects Instagram limits with hourly/daily caps
- **Content Analysis**: Comments match post content, mood, and topics
- **Safe Mode**: Testing environment with mock data

### 🎯 Campaign Marketplace
- **Brand Partnerships**: Companies create campaigns for influencers
- **Intelligent Matching**: Algorithm matches campaigns to suitable influencers
- **Earnings Tracking**: Automatic fee calculation and payment tracking
- **Application System**: Apply, get accepted, complete campaigns

### 🔐 Security & Encryption
- **AES-256-GCM Encryption**: Instagram credentials encrypted with APP_KEY
- **CSRF Protection**: All forms protected with tokens
- **Rate Limiting**: Prevents abuse with database-tracked limits
- **Input Sanitization**: All user input properly sanitized

### 📊 Analytics & Reporting
- **Real-time Dashboard**: Comment stats, earnings, campaign progress
- **Activity Tracking**: Detailed logs of all user actions
- **Weekly Charts**: Visual analytics with Chart.js
- **Performance Metrics**: Success rates, engagement tracking

### 💎 Modern UI Design
- **Glassmorphism**: Beautiful backdrop-blur effects with transparency
- **Pastel Colors**: Soft, Instagram-inspired color palette
- **Responsive Design**: Works perfectly on mobile, tablet, desktop
- **Dark Mode Support**: Built-in theme switching

## 🚀 Quick Start

### Requirements
- **PHP 8.0+** with extensions: PDO, cURL, mbstring, OpenSSL
- **MySQL 5.7+** or **MariaDB 10.3+**
- **Composer** for dependency management
- **Web Server** with mod_rewrite (Apache/Nginx)

### Installation

1. **Clone & Setup**
```bash
git clone <repository-url> influenxy
cd influenxy
composer install
```

2. **Environment Configuration**
```bash
cp .env.example .env
# Edit .env with your settings:
# - Database credentials
# - RapidAPI key for Instagram
# - APP_KEY (32 characters)
# - Stripe keys (optional)
```

3. **Database Setup**
```bash
# Import the provided database
mysql -u username -p database_name < smartbm8_influenxy.sql
```

4. **File Permissions**
```bash
chmod 755 logs tmp public/uploads
chmod +x workers/run_workers.sh  # Linux/Mac only
```

5. **Web Server Configuration**

**Apache (.htaccess included)**
```apache
DocumentRoot /path/to/influenxy
```

**Nginx**
```nginx
server {
    root /path/to/influenxy;
    index index.php;
    
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    
    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.0-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
    }
}
```

### Environment Variables

```env
# Application
APP_NAME="Influenxy"
APP_ENV=production
APP_DEBUG=false
APP_KEY=your-32-character-secret-key-here

# Database
DB_HOST=localhost
DB_NAME=smartbm8_influenxy
DB_USER=your-db-user
DB_PASS=your-db-password

# Instagram RapidAPI
RAPIDAPI_KEY=your-rapidapi-key
IG_HOST_COMMENTS=instagram-scraper-stable-api.p.rapidapi.com
IG_HOST_METADATA=instagram-scraper-stable-api.p.rapidapi.com
SAFE_MODE=true  # Set to false for production

# Optional: Stripe for payments
STRIPE_SECRET_KEY=sk_test_your-key
STRIPE_PUBLIC_KEY=pk_test_your-key

# Workers & Rate Limiting
MAX_COMMENTS_PER_HOUR=10
MAX_COMMENTS_PER_DAY=100
COMMENT_DELAY_MIN=30
COMMENT_DELAY_MAX=360
```

## 🤖 Background Workers

### Setup Workers (Linux/Mac)

1. **Test Workers**
```bash
cd workers
./run_workers.sh health    # Health check
./run_workers.sh all       # Run all workers once
```

2. **Install Cron Jobs**
```bash
./run_workers.sh install-cron
```

This installs:
- **Post Scheduler**: Every 15 minutes (detects new posts)
- **Comment Executor**: Every 5 minutes (posts scheduled comments)

### Manual Worker Control

```bash
# Run specific workers
./run_workers.sh scheduler  # Detect new posts
./run_workers.sh executor   # Execute pending comments

# Monitor
./run_workers.sh status     # Show worker status
tail -f ../logs/app.log     # Watch logs
```

### Windows Setup

For Windows/cPanel hosting, set up scheduled tasks:

**Post Scheduler** (every 15 minutes):
```
php /path/to/influenxy/workers/post_scheduler.php
```

**Comment Executor** (every 5 minutes):
```
php /path/to/influenxy/workers/comment_executor.php
```

## 🎯 Usage Guide

### For Influencers

1. **Sign Up**: Create account with Instagram username
2. **Connect Instagram**: Securely store your credentials (encrypted)
3. **Choose Subscription**: Select Basic, Pro, or VIP plan
4. **Auto Comments**: System automatically exchanges comments with other users
5. **Apply to Campaigns**: Browse and apply to brand campaigns
6. **Earn Money**: Complete campaigns and track earnings

### For Brands/Companies

1. **Company Account**: Register as a company
2. **Create Campaigns**: Set budget, requirements, target audience
3. **Review Applications**: Accept/reject influencer applications
4. **Track Progress**: Monitor campaign completion
5. **Pay Influencers**: System calculates fees automatically

### Admin Panel

Access `/admin` with admin account to:
- Monitor all users and campaigns
- View system statistics
- Manage subscriptions
- Review comment activity

## 🔧 API Endpoints

### Health & Monitoring
- `GET /healthz` - Basic health check
- `GET /selftest` - Comprehensive system test

### Authentication
- `POST /login` - User login
- `POST /signup` - User registration
- `GET /logout` - Logout

### Instagram Integration
- `POST /ig/connect` - Connect Instagram account
- `POST /ig/refresh` - Sync new posts
- `GET /ig/status` - Connection status

### Campaigns
- `GET /campaigns` - List available campaigns
- `GET /campaigns/{id}` - Campaign details
- `POST /campaigns/apply` - Apply to campaign

### Payments
- `POST /checkout/{plan}` - Create Stripe checkout
- `POST /webhooks/stripe` - Stripe webhook handler

## 🧪 Testing

### Safe Mode

Set `SAFE_MODE=true` in `.env` to:
- Use mock Instagram API responses
- Generate fake comments without real API calls
- Test all functionality safely

### Manual Testing

```bash
# Test health endpoints
curl https://yourdomain.com/healthz
curl https://yourdomain.com/selftest

# Test workers
cd workers
php post_scheduler.php
php comment_executor.php
```

## 🎨 Customization

### UI Theming

Edit `app/Views/layout/base.twig` to customize:
- Color palette (Tailwind config)
- Glassmorphism effects
- Animation timings
- Background gradients

### Comment Templates

Modify `app/Services/CommentGeneratorService.php`:
- Add new comment categories
- Customize comment templates
- Adjust AI logic
- Add new emojis/reactions

### Rate Limits

Adjust in `.env`:
```env
MAX_COMMENTS_PER_HOUR=10    # Hourly limit per user
MAX_COMMENTS_PER_DAY=100    # Daily limit per user
COMMENT_DELAY_MIN=30        # Minimum delay (minutes)
COMMENT_DELAY_MAX=360       # Maximum delay (minutes)
```

## 📊 Database Schema

Key tables:
- **users**: User accounts and Instagram credentials
- **ig_posts**: Detected Instagram posts
- **comment_jobs**: Scheduled comment tasks
- **campaigns**: Brand campaigns
- **campaign_applications**: Influencer applications
- **subscriptions**: User subscription status
- **activity_logs**: All user actions

## 🔒 Security Features

- **Encrypted Storage**: Instagram passwords encrypted with AES-256-GCM
- **CSRF Protection**: All forms include CSRF tokens
- **Rate Limiting**: Database-tracked limits prevent abuse
- **Input Validation**: All user input sanitized and validated
- **SQL Injection Protection**: PDO prepared statements
- **XSS Prevention**: Twig auto-escaping enabled

## 🚀 Deployment

### Production Checklist

1. Set `APP_ENV=production` and `APP_DEBUG=false`
2. Set `SAFE_MODE=false` for real Instagram API
3. Configure proper `APP_KEY` (32 characters)
4. Set up SSL certificate
5. Configure firewall rules
6. Set up database backups
7. Configure log rotation
8. Test all functionality

### Performance Optimization

- Enable opcache in PHP
- Use Redis for sessions (optional)
- Configure CDN for static assets
- Optimize database indexes
- Set up monitoring/alerting

## 📞 Support

### Common Issues

**"Failed to connect Instagram"**
- Check RapidAPI key and quota
- Verify Instagram credentials
- Check SAFE_MODE setting

**"Database connection failed"**
- Verify database credentials
- Check database server status
- Ensure database exists

**"Workers not running"**
- Check cron job configuration
- Verify file permissions
- Check worker logs

### Getting Help

1. Check logs in `logs/app.log`
2. Run `/selftest` endpoint
3. Verify environment configuration
4. Test workers manually

## 📄 License

This project is proprietary software. All rights reserved.

## 🙏 Acknowledgments

- **Fat-Free Framework**: Lightweight PHP framework
- **Twig**: Template engine
- **Tailwind CSS**: Utility-first CSS framework
- **Chart.js**: Beautiful charts
- **RapidAPI**: Instagram API access

---

Built with ❤️ for the influencer community
